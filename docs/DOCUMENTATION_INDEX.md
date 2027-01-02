# NV oOS Documentation Index

**Last Updated:** January 2, 2027
**Plugin Version:** 1.2.45
**MCP Version:** 2026-07-28

This document provides a comprehensive index of all documentation available for the Open Operator System (NV oOS) plugin.

> **JANUARY 2, 2027 UPDATE (v1.2.45):** **Profile living knowledge graph explorer — opt-in 3D view + focal navigation (Proposal 236/237, #9223–#9241)** — lazily loaded `three` 0.188 + `3d-force-graph` 1.82 (3D button, ~241 kB gzip lazy chunk, WebGL fallback, `dim=3d` deep link), z wing floors (Map = memory-palace depth floors, Clusters seeds the 3D force layout), `− · % · + · Fit` camera controls (`+`/`-`/`0`), screen-space collision-free label LOD, zoom-adaptive spheres with hemisphere/rim lighting and fog, second-click grab mode (raycast-dragged ball), orbit re-aim on drop, fixed 3D Spread slider, drawer Recentre + 4-way move pad (`C` key, keyboard table route), leading + trailing 120 ms time-machine throttle; default Everything view = Clusters, hidden similarity/reference families, colour by node type; profile-repo sync installs the root `LICENSE`, adds a ← Profile link and links the constellation image; skills attach to their products (99 `product contains skill` edges). **Content Graph 1.1.0 → 1.3.1 (Proposal 238, #9228/#9234/#9242/#9245–#9247/#9250)** — label level-of-detail (1.2.0), opt-in 3D lens + accessible Node list table view (1.3.0: 3D Force / 3D Layers layouts, `visual_3d_enabled` + `nvoos_content_graph/enable_3d`, local vendored 3d-force-graph bundle with 37 licence files), 1.3.1 restores the tracked runtime bundle, adds screenshots 10/11 and a 65-check `verify-3d-lens.js` build gate + leading + trailing `sync3D()` throttle; 172 → 0 PCP warnings (`%i` placeholders, scoped `phpcs:enable`, `DbTest` prepare emulation) and a clean-report-tolerant build step. **Forge Bridge 0.9.0 → 0.9.1** — 26 → 0 PCP warnings (`%i`, hidden disable-leak fixed), minimum WordPress 6.2, immutable 0.9.0 tag → 0.9.1 POT/upgrade notice/ZIP. **npm alpha.6** — 21 packages synced to `0.1.0-alpha.6` (missing `type: module`, adapt script, SPDX, peerDependencies, LICENSE, repository block, `server.json` parity), published and `latest` moved. **Proposals 237/238** added and indexed; skills updated (`mcp-ai-wpoos-content-graph-spa` 3D lens + twin contract, git-ops profile-repo-sync + worktree index, updates `distribution-sync.md` runbook, wporg-submission PCP cleanup mechanics, wp-security-audit `%i`). Counts: tools **unchanged ~413 base + ~1,486 Pro (~1,899)**, chat providers 19, addons 37, packages 30, security classes 13, base REST controllers 37, coding-time skills 103, catalog 2026.12.20 (266 models, 18 catalog providers); content-graph **1.3.1**, forge-bridge **0.9.1**. Stale 1.2.43 ZIPs (30 files) + superseded content-graph v1.1.0/v1.2.0/v1.3.0 and forge-bridge v0.9.0 ZIPs (8 files) removed. Plan: `docs/project/plans/1.2.45-docs-catch-up.md`.

> **JANUARY 2, 2027 UPDATE (v1.2.44):** **Profile living knowledge graph (Proposal 236, #9206/#9210/#9212/#9213/#9215/#9216)** — new MIT example `examples/nvoos-profile-graph` (0.1.0): one read-only generator over NV oOS repo facts → `graph.json` → date-versioned README constellation SVG + OG card, a Vite + Cytoscape.js explorer (teal dark theme, relationship filters, Map · Clusters · Rings · Grid layouts, spread/node-size sliders, label modes, deep links, wing/room grouping, evidence-only toolkit/proposal/skill cross-links), a generated request-flow SVG, and OKF/JSON/CSV/GraphML exports, with a `nvoos-release` `repository_dispatch` step in the release workflow. **Pro meta sanitization fixed** — the JetEngine meta helper preserves arrays/objects (17 array + 5 object keys, typed sanitizers + REST schemas, #9207) and the records REST controller registers `sanitize_meta_number()` instead of raw `floatval()` (#9211). **OKF `regenerate_index()` rescans the bundle** via `browse( $path, $fresh )` (#9214). **npm advisories cleared** — ws 8.23.4, js-yaml 4.3.3, glob 15.0.20 (33 Dependabot alerts across 13 trees, #9202); actionlint computes PR changes from git (#9200); 29 PHPCompatibility false positives silenced + `CredentialTest` expiry sentinel (#9209); mirror syncs stop force-moving published tags (#9204); 21 mirror READMEs gain banners/screenshots/listings (#9201/#9203). `ARCHITECTURE.md` reconciled to the 1.2.43 counts (#9198); 12 skills updated in-window; the plugin and wp.org-submission skills split under Zed's 100 KB limit. Counts: tools **unchanged ~413 base + ~1,486 Pro (~1,899)**, chat providers 19, addons 37, packages 30, security classes 13, base REST controllers 37, coding-time skills 103, catalog 2026.12.20 (266 models, 18 catalog providers), examples **+1** (`nvoos-profile-graph` 0.1.0). Stale 1.2.42 ZIPs (30 files) removed. Plan: `docs/project/plans/1.2.44-docs-catch-up.md`.

> **DECEMBER 30, 2026 UPDATE (v1.2.43):** **Astro Forge visual-parity loop completed** (Proposal 230, #9162–#9178) — tested feed-band model + Topic mix / Latest / One per topic view switcher, Shopify product quick-view dialog from the rail endpoint, recorded text + build pixel baselines seeded from `sites/<name>.verify`, the parity contract as the one blocking deploy gate, the advisory AI editor step (`lib/parity-editor.ts`), the dead-CMS asset check scoped to loaded assets and the unknown same-origin API asset gate (`assets.unknown-api-asset`, Proposal 229 §8.46), plus DTCG token-alias resolution + derived `accent-hover` and the `media.endpoints` route generator (NUGL close-out). **Pro addon PHP floor 8.1 → 8.2** (base stays 8.1) and composer advisories cleared across root / pro / app-skeleton / content-graph locks (TCPDF 7.0.35, Filament 5.12.7, laravel/framework 13.50.0, Symfony 7.4.27, nesbot/carbon 3.17.0); npm minimatch 11.0.31 + postcss-selector-parser 6.1.6/7.1.8 clear 21 Dependabot alerts (pillow 1916 stays open). **CRM base+Pro fatals fixed** (#9182/#9183); Laravel estate `deployment_machine_tools` config rename (#9159) + `frankenphp-worker.php` ignore (#9169) + **Laravel 13 app-skeleton** (#9195: framework 13.50.0, PHP 8.3, PHPUnit 12); **Proposal 234 agent-workspace adoption** (#9180/#9192 — AGENTS.md 83-line router, CLAUDE.md 482 lines, new `.context/agent-inventory.md` / `agentic-security.md` / `skill-authoring.md`, `docs/project/CONSTITUTION.md`, root skill validators, 44 skills touched, payload 43,982 B / 46,000 B); dictation-app agent workspace (#9184). Counts: tools **unchanged ~413 base + ~1,486 Pro (~1,899)**, chat providers 19, addons 37, packages 30, security classes 13, base REST controllers 37, coding-time skills 103, catalog 2026.12.20 (266 models, 18 catalog providers). Stale 1.2.41 ZIPs (27 files) removed. Plan: `docs/project/plans/1.2.43-docs-catch-up.md`.

> **DECEMBER 25, 2026 UPDATE (v1.2.42):** **Architectural Design 3D/BIM + Blender bridge** (Proposal 233, Track A, #9138) — 8 Pro `arch_*` tools with a pure-PHP glTF fallback, `mcp_ai_arch_scene`/`arch_job` CPTs, an optional `addons/blender-worker` sidecar and a default-OFF `blender_3d` MCP tool group. **Video Production AI-generation depth** (Proposal 233, Track B, #9138) — 7 Pro `video_*` tools, shot-list/storyboard/timeline CPTs, media-worker assemble/caption routes. **Astro Forge visual-parity loop** (Proposal 230, #9134/#9142/#9146) — visual contract + dependency-free SSIM, per-page parity contracts, design↔build class-set diff, NUGL parity close-out. **Laravel estate multi-channel messaging** (#9149–#9153) — `whatsapp`/`brevo`/`notify_lk` connection types + channel-agnostic send layer + WhatsApp inbound webhook. **BOLA fix** (#9127) on `embedded-client-config`/`vector-store-preload`. **wp.org plugin commerce + MCP parity** (Proposal 232, #9135) — Content Graph 1.1.0, Design System 1.0.3, Forge Bridge 0.9.0, Media Studio 1.0.3; `nvoos/wifi` proprietary. Counts: tools **+15 Pro ~413 base + ~1,486 Pro (~1,899)**, chat providers 19, addons **37** (new `blender-worker` 0.1.0), packages 30, security classes 13, base REST controllers 37, coding-time skills 103, catalog 2026.12.20 (266 models). Plan: `docs/project/plans/1.2.42-docs-catch-up.md`.

> **DECEMBER 25, 2026 UPDATE (v1.2.41):** **Content Graph 1.0.14 continuous lens exploration** (Proposal 231, #9108/#9111) — six additive, opt-in explorer capabilities (lens mode, depth-field focus, view presets, basis chips, cluster level-of-detail, auto-pilot tour) plus two Proposal 065 npm packages. New **ShedCloud client-app tier** (Proposal 200, #9104 — `addons/shed-client` 0.1.0-alpha.1 + `examples/nvoos-shed-pilot`) and **MCP Gateway** tool-prefix validation (Proposal 225). `research_product` gpt-6 `max_completion_tokens` 400 fix (#9102). Twelve npm advisories patched (#9107/#9112/#9113). Media Studio Live Preview blueprint + NV Digital palette (#9109/#9110); WooCommerce `set_id()` trap docs (#9103). Three new skills (`design-stitch-design-framework`, `hermes-mcp-orchestration`, `hermes-bmad-context`) + a skill placement guard. Counts: tools **unchanged ~413 base + ~1,471 Pro (~1,884)**, chat providers 19, addons **36** (new shed-client, content-graph 1.0.14), packages 30, security classes 13, base REST controllers 37, coding-time skills 103, catalog 2026.12.20 (266 models). Plan: `docs/project/plans/1.2.41-docs-catch-up.md`.

> **DECEMBER 22, 2026 UPDATE (v1.2.40):** **Robotics Mathematics Pro Toolkit** (Proposal 220, #9090) — 18 deterministic `robo_math_*` Pro tools (rotations, transforms, forward/inverse kinematics, Jacobian, workspace, triangulation, LiDAR-to-points, sensor fusion, Kalman filter, path/obstacle/trajectory planning, PID step, simulate-step-response, RL policy evaluation, reward aggregation, deterministic SVG plot; gated by `enable_robotics_math_toolkit`, pure-PHP, advisory/off-robot, REP 103, 20-fixture oracle catalog). New **Python media-worker sidecar** (`addons/media-worker-py` 0.1.0 — 2D geometry, CRS, barcode decode, audio analysis/metadata; Node media worker proxies it). **Fleet Operator** operator MCP loop unblocked + **NV oOS WebUI bundle** (`extensions/nv-oos-webui-ops`); **Docs Hub 0.17.1 → 0.17.2** (directory links resolve to their landing page); **dictation app** Unsloth Stage-2 provider, app 0.6.0. Counts: tools **+18 Pro ~413 base + ~1,471 Pro (~1,884)**, chat providers 19, addons **35** (Docs Hub 0.17.2, new media-worker-py 0.1.0), packages 28, security classes 13, base REST controllers 37, coding-time skills 100, catalog 2026.12.20 (266 models). Plan: `docs/project/plans/1.2.40-docs-catch-up.md`.

> **DECEMBER 21, 2026 UPDATE (v1.2.39):** **December 20, 2026 model catalog refresh (`2026.12.20`, #9054)** — 266 models across 18 catalog providers (new `gpt-6.3-astra`, `gemini-helium`, `gemini-live-1`/`-duplex-1`, `gemini-transcribe-1`/`-live-1`, `gemini-decision-1`/`-2`, `gemini-nano-banana-3`; the `gpt-5` family and `gemini-4-argon` retired with migration entries). A new optional `modality` field marks the 19 non-chat entries (image, video, realtime, transcribe, decision) and `get_models_by_provider()` defaults to chat-only. **MCP Gateway 0.6.0** adds the Proposal 215 route-ladder failover, breaker and admin-token rotation. **Docs Hub 0.13.0 → 0.17.1** adds the sidebar folder tree, design-system branding, lint accuracy pass, broken-link out-of-scope filter and the react-markdown v10 callout/inline-code fix. **Astro Forge** gains Proposal 216 site MCP operator controls, publication-gate triage and shared-mirror deploy notes; the **dictation app** adds the Stage-2 provider chain; learning-repo patterns add storefront cart math, ECA accessibility, cart UI states and the `misk-example` theme; `bin/check-content-html.php` added. Counts: tools ~413 base + ~1,453 Pro (~1,866, unchanged), chat providers 19, addons 34 (Docs Hub 0.17.1, MCP Gateway 0.6.0), packages 28, security classes 13, base REST controllers 37, coding-time skills 100, catalog 2026.12.20 (266 models). Plan: `docs/project/plans/1.2.39-docs-catch-up.md`.

> **DECEMBER 19, 2026 UPDATE (v1.2.38):** **Unsloth joins as the 19th chat provider** (Proposal 213) — a local, runtime-discovered OpenAI-compatible server (required API key stored encrypted and never echoed, `enable_tools: false` by default, streaming, thinking mode, vision) registered across the router, model config, admin settings/AJAX, embedded backend registry, Pro inference-backend selector, `lib/core` and the Laravel/Craft/WordPress `SettingsStore` maps. **Docs Hub 0.13.0** lands knowledge-base parity (Proposal 212: app-shell routing/SEO, `llms.txt` + Docs MCP + Markdown export, privacy-first analytics/feedback, opt-in Ask AI assistant, wp-admin docs editor, opt-in GitHub PR authoring). **Graphic Editor Plus `add_logo`** gains a content-aware 25-box placement grid, busyness-driven size ladder, brand-hierarchy `logo_role`, anchor policy + `logo_allowed_anchors`, and solid-patch rescue + co-brand separation. **Media Studio 1.0.2** clears the wp.org review findings; **Vite/semver** advisories close (three `glob` alerts stay open in #8866); Flowhub test isolation + CLI stub and the Velocity sync preflight fixed. Counts: tools ~413 base + ~1,453 Pro (~1,866, unchanged), chat providers 19, addons 34 (Docs Hub 0.13.0, Media Studio 1.0.2), packages 28, security classes 13, base REST controllers 37, coding-time skills 100, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.38-docs-catch-up.md`.

> **DECEMBER 17, 2026 UPDATE (v1.2.37):** **Two new Pro toolkits ship** — Robotics Training (Proposal 210: 24 `robotics_*` tools gated by `enable_robotics_training_toolkit`, Team Academy + the off-robot read-only Robot Companion under `enable_robot_companion`) and Flowhub Order Ahead (Proposal 211: 5 `flowhub_*` tools, OAuth2/Auth0 client, signed postback REST controller, WP-CLI). **ACP sessions become durable** (`{prefix}mcp_ai_acp_sessions`, transcript projection, hourly reconcile, privacy export/erase; Laravel `nvoos_acp_sessions` + `DatabaseAcpSessionStore` + reconcile/prune commands) and `nvoos-acp` ships 0.1.3. **MCP Gateway 0.5.1** adds per-user OAuth site binding, `GATEWAY_OAUTH_PUBLIC_SITES`, tool titles and an OAuth-first landing page; **Claude Gateway Plugin 0.1.4** scrubs the directory text scan. Proprietary licensing documented as source-available with Complete Console third-party notices; `graphic_editor_plus` gains vision-aware logo placement; Media Studio wp.org PCP matrix and a clean ZIP; Content Graph 1.0.13 Related Content fixes. Counts: tools ~413 base + ~1,453 Pro (~1,866, +29 Pro), addons 34 (MCP Gateway 0.5.1, Claude Gateway Plugin 0.1.4), packages 28 (`nvoos-acp` 0.1.3), security classes 13, base REST controllers 37, coding-time skills 100 (new `flowhub-order-ahead`), catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.37-docs-catch-up.md`.

> **DECEMBER 14, 2026 UPDATE (v1.2.36):** **ACP v1 registry agent and dual-host bridge** — the MIT `@nvdigitalsolutions/nvoos-acp` 0.1.0 stdio adapter (registry id `nv-oos`) connects Zed, JetBrains and any ACP client to a WordPress or Laravel assistant; the ACP core (protocol, sessions, chat bridge, approval broker) moves into `lib/core`, WordPress mounts `/wp-json/mcp-ai/v1/acp` behind `enable_acp_server` (404 when off; guest tokens rejected; PHP 8.2+ and `lib/core` required), Laravel mirrors `/api/v1/acp*`, and `/.well-known/ai-peer` advertises the bridge. **Bootstrap autoload** skips classmap-resolvable guarded requires and lazy-loads the Pro vendor autoloader. **MCP Gateway 0.4.0** adds MCP `2025-11-25` negotiation, `GET /mcp` 405 for SSE, `MCP-Protocol-Version` validation, key labels/fingerprints, Cloudflare Access JWT identity and a deploy-verify sync job; **Claude Gateway Plugin 0.1.3**. **Forge Bridge 0.8.0** adds cannabis licence verification, team invitations/appeals, brand link queue/matcher and read-only listing REST meta; **Fleet Operator 1.1.0** adds Claude Code/Codex configs; **Astro Forge** adds record-origin proxy default, walk prerender, port probe, SVG media placeholder, Pagefind facets, spacing tokens and `forge gate-install`/`gate-link`. Fixed the cron migration priority skip and transcript-retention wiring. Counts: tools ~413 base + ~1,424 Pro (~1,837), addons 34 (Fleet Operator 1.1.0, MCP Gateway 0.4.0, Claude Gateway Plugin 0.1.3; forge-bridge 0.8.0), packages 28 (`nvoos-acp` 0.1.0), security classes 13, base REST controllers 37, coding-time skills 99, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.36-docs-catch-up.md`.

> **DECEMBER 14, 2026 UPDATE (v1.2.35):** **Forge Bridge 0.7.0** adds claimable listings and owner accounts — passwordless owner sign-in (`/auth/request-code` → `/auth/exchange`, a revocable portal token stored hashed with a 7-day TTL, throttled per IP and per address), `/claims/*` for create/verify/dispute/transfer/accept, allowlisted `/listings/{key}` edits with field-level pending diffs and approve/reject moderation, `/listings/{key}/managers`, and a data-layer write guard that reverts unauthorised column changes and refuses meta writes. The window also carries two chat-client bugs and two security defects where the plugin **reported protection it did not have**. **AI-safety enforcement**: `WP_MCP_AI_AI_Safety_Guard` reads `enable_prompt_injection_detector`, `prompt_injection_sensitivity`, `prompt_injection_mode`, `enable_pii_filter`, `pii_filter_patterns`, `pii_filter_side` and `pii_filter_mode` on the WordPress chat path — previously declared, validated, scored by `WP_MCP_AI_Security_Posture` and consumed only by the Laravel adapter. Screening vetoes at `wp_mcp_ai_pre_chat_message`, request redaction transforms at `wp_mcp_ai_chat_messages` (a veto hook cannot rewrite), response handling runs at `wp_mcp_ai_pre_response_render`; the system prompt is never scrubbed, and `pii_filter_side` now defaults to `request`. **Guest rate limiting** keys through `wp_mcp_ai_get_client_ip()` and honours `rate_limit_by` (`user_id` / `ip` / `both`), so a CDN edge no longer collapses every visitor into one bucket; `wp_mcp_ai_trusted_proxies` is required behind Cloudflare. **`{session_id}`** survives `esc_url_raw()` and **`chat_theme`** reaches the browser (default moves `light` → `auto`). `wp_mcp_ai_prompt_injection_detected` has one contract, `($detection_result, $text, $assistant_id)`. New `mcp-ai-wpoos-public-chat-bubble` skill; six bundled mirrors re-synced. Counts: tools ~413 base + ~1,424 Pro (~1,837), addons 34 (Media Studio 1.0.1), security classes 13, base REST controllers 37, coding-time skills 99, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.35-docs-catch-up.md`.

> **DECEMBER 12, 2026 UPDATE (v1.2.34):** **v2 onboarding is the default first run** (Proposal 197) — Site Brief, recommendation, Cloud/BYOK connection, cost consent and caps, eight-pillar verification, first win, and five presets; the legacy wizard stays behind `WP_MCP_AI_ONBOARDING_V1`. **CRM communications intelligence** (Proposal 194, P1/P2) adds DND v2 (absent row = clear), typed associations, a tag registry, sending identity/reputation, workflow wait/re-entry, lost-reason/speed-to-lead and bot-persona/NPS primitives. **Workspace snapshot export/import** adds a secret-redacted bundle, dry-run planner, WordPress/Laravel stores, a Pro console Workspace tab and four Pro tools (`manage_crm_dnd`, `manage_crm_association`, `export_workspace_snapshot`, `import_workspace_snapshot`). **Astro Forge** renders legacy TagDiv/WPBakery shortcodes, hardens Photon/media caps, adds `scale_reference`, and ships Forge Bridge 0.6.1 management-probe exemption; Media Studio 1.0.0 gains a public mirror. **Runtime trust & evaluation hardening** (Proposal 198, #8933) adds response-confidence extractors and isotonic calibration, dataset contracts and eval evidence, PSI/KSWIN/Page-Hinkley drift plus the degradation suite, trust quarantine, router weights/regret and semantic rulers — all off by default, with `ml_train` gaining `metric_baseline`/`degradation` and Epic 8 parked at its data gate. Fixes: onboarding form wipe/rollback reset, the `CampaignStoreInterface` autoload fatal, DND missing-record semantics, management-health headers after output. Counts: tools ~413 base + ~1,424 Pro (~1,837), addons 34, security classes 12, base REST controllers 37, coding-time skills 98, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.34-docs-catch-up.md`.

> **DECEMBER 11, 2026 UPDATE (v1.2.33):** the **CRM workspace** lands on both runtimes (Proposal 195 loops 1–10, Proposal 196) — a tabbed Contacts/Companies/Deals/Inbox/Segments/Campaigns/Insights/Records surface in the WP admin SPA and the Complete Console, Contact 360, a six-metric home cockpit, a drag/keyboard pipeline board and a campaign wizard; the Laravel runtime serves `/api/v1/crm/*` with the stage ledger, timeline, attribution, pipeline summary, inbox read model and per-estate tenant scoping. **+5 Pro** (`get_contact_timeline`, `get_crm_attribution`, `manage_crm_segment`, `manage_crm_campaign`, `get_crm_campaign_performance`); the CRM support layer loads before `init`. **Laravel toolkit parity** closes `email-marketing` 7/7, `project-management` 19/19 and `places` 11/13 (Places API New enrichment/search, import/research, filters, aggregate/write). **Media Studio 1.0.0** ships standalone WordPress.org packaging; **MCP Gateway 0.3.4** publishes a read-only demo key; the licence scope preface is restored in `LICENSE`. Fixes: inverted image-mask opacity, CRM empty-touch attribution and campaign-id cache, pipeline double counting. Counts: tools ~413 base + ~1,420 Pro (~1,833), addons 34, security classes 12, base REST controllers 37, coding-time skills 98, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.33-docs-catch-up.md`.

> **DECEMBER 10, 2026 UPDATE (v1.2.32):** **Canvas Studio** (media-studio 0.8.0) ships a layer-based, mask-first editing surface with a Konva stage, an edit graph, Brand Lock and signed composite export; **Nano Banana 3** adds five base image tools and hard-mask validation; two OKF tools (`okf_read_concepts`, `okf_patch_concept`) and two POD Pro tools (`print_master_preflight`, `print_product_match`) join the registries; the licence boundary gate reads SPDX tags and rejects two licences on one file. The post-catch-up window (#8852–#8870) pins the Turnstile action, adds an opt-in page-header type scale, validates variations in the publish guard, bumps unzipper/css-select/Carbon and records the product-photography/duplication guidance. Counts: tools ~413 base + ~1,415 Pro (~1,828), addons 34, security classes 12, base REST controllers 37, coding-time skills 98, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.32-docs-catch-up.md`.

> **DECEMBER 8, 2026 UPDATE (v1.2.31):** default-data seeding is one-shot, locked and idempotent — `WP_MCP_AI_Seed_Guard` (atomic lock, versioned gate, `notoptions` re-read, registry ceiling) replaces the `admin_init` inserts in the team and task-plan seeders, and `includes/knowledge-base/seed-registry.json` is the new expected-count authority (mirrored in the Content Graph AI Platform). Proposal 191 adds the CRM business profile and import gate (**+2 Pro**); the Astro Bridge maps WooCommerce 11 cart/checkout (1.3.2); the Astro Forge adds cache/prewarm hardening and a media-manifest stage; dead activity logging routes through the logger; minimatch 11.0.10; and 56 accidentally committed temporary bridge-package files are removed. Counts: tools ~406 base + ~1,413 Pro (~1,819), addons 34, security classes 12, base REST controllers 37, coding-time skills 98, catalog 2026.12.07 unchanged. Plan: `docs/project/plans/1.2.31-docs-catch-up.md`.

> **DECEMBER 3, 2026 UPDATE (v1.2.29 post-window, #8644–#8675):** the pilot-readiness enforcement stack lands on the same 1.2.29 line — the REST policy gate (`rest_pre_dispatch`; 401 + Bearer challenge, 403, 428, 403 `policy_core_missing`), the `db_*` resource plane and tenant-column write refusal, the twelve-case negative matrix, the WordPress audit chain (`{prefix}mcp_ai_audit_chain`, HTTPS external writer, 6-year/180-day retention, `wp mcp-ai audit verify|export|retain|tail`), LangSmith/JSONL eval import with PII scrubbing, the review queue + rubric v1, the provider matrix with Wilson intervals, local-mode manifests + smoke repeats, the host-free `ClaimNormalizer`, and the Python `TokenProvider` (PKCE/RFC 8707) + W3C trace propagation. The gateway matches policy on namespaced claims/scopes and a signature-valid token with no `aud` is a hard 401. Cognition ships the Builder Profile (Proposals 179/180) and the MongoDB PD-11 evidence pack lands. Counts are unchanged (tools ~1,769, addons 34, catalog v2026.11.03, security classes 12, base REST controllers 36); 36 `@since` tags reading 1.2.30–1.2.32 are corrected to 1.2.29; no stale build ZIPs. Plans: `docs/project/plans/1.2.29-docs-catch-up.md` and `docs/project/plans/1.2.29-post-docs-catch-up.md`.

**Total Documentation:** 1,600+ files across docs/, root, and archive directories

> **NOVEMBER 26, 2026 UPDATE (v1.2.24):** THE **CROSS-LANGUAGE DOCUMENTATION AND LICENCE CONTRACT** LANDS (PROPOSAL 166, P8–P12 — ONE `SPDX-License-Identifier` LINE EQUAL TO THE NEAREST MANIFEST (`.github/docs-scopes.json`, 13 SCOPES; `UNLICENSED` → `LicenseRef-Proprietary`) PLUS A PURPOSE HEADER (`@fileoverview` FOR TS/JS/ASTRO, `//!` FOR RUST) ON EVERY FIRST-PARTY SOURCE FILE: **2,237** VERIFIED INSERTIONS ACROSS **2,247** IN-SCOPE FILES, GENERATED BUNDLES EXCLUDED. THE CONTRACT IS A RATCHET — `.github/docs-budget.json` BASELINES THE **2,078** FILES STILL MISSING A PURPOSE STATEMENT, `bin/check-file-docs.php` + `bin/lib/header-contract.php` ENFORCE THE SHAPE, `bin/check-license-boundary.sh` ENFORCES THE LICENCE SPLIT, AND THE NEW **`Docs Contract`** WORKFLOW RUNS A SELF-TEST, SCOPE AUDIT, LICENCE BOUNDARY, FOLDER-README CHECK AND A **NEW-FILES-ONLY** GATE ON PRS. RUST: CRATE/MODULE DOCS **153/153** ENFORCED, `missing_docs` **739** MEASURED AND BEST-EFFORT, THREE FOLDER READMEs. BOTH BUNDLERS (ESBUILD INCLUDED) EMIT THE BANNER THE ARTEFACTS ALREADY CARRIED. **LARAVEL PRODUCTION-TOOLKIT PARITY** (164) CLOSES THE DOCUMENT FAMILY (`generate_pdf` WITH A TIERED COMPOSER AND A DECLARED FIDELITY CLASS, SPREADSHEET WRITE HALF + FREEZE/COMPUTE, PRO WORD, DOCS CORPUS ×5, ARCHIVE-AS-STATE, `pro_batch_ocr` OVER THE EXTRACT→RENDER→RECOGNISE LADDER, VISION OCR ON REAL PAGE IMAGES, AND A CONTROLLED-DOCUMENT LIFECYCLE GROUNDED IN ISO 9001 §7.5.2/7.5.3 AND PART 11), **STREAM-COPY `extract_audio`**, `transcribe_video` + `generate_video_captions`, `resize_image_smart`, **TUS** CHUNKED UPLOADS (`nvoos_upload_sessions`), A FILE-DERIVATIVE STORE, PRODUCED-FILE→SOURCE LINKS, RETENTION FROM A TRIGGER, AND ONE NULLABLE JSON PROVENANCE COLUMN ON AGENT MEMORY (TEN CAPTURE FIELDS HAD BEEN VANISHING UNDER `success: true`). THE **TOOLKIT REGISTER** REPLACES GUESSWORK: `lib/core/resources/toolkit-parity-decisions.json` RECORDS EVERY **DECLINED** (SUBTRACTED) AND **DEFERRED** (BLOCKED ON A NAMED PREREQUISITE) SLUG WITH ITS REASON, AND `bin/toolkit-parity.php` FAILS ONLY WHEN A SERVED SLUG DISAPPEARS — **CRM 13/13**, **ECA-MANAGEMENT 22/22**, **F&B 21/23**, PAPER-STORE 2/2, OKF 2/2, `toolkit_cpt`, `capture_webpage_screenshot` OVER INLINE BYTES, FOUR TOOLKITS CLOSED. THE **MEDIA WORKER COMPOSES** (`xfade`/`acrossfade` WITH CUMULATIVE OFFSETS AND A LATENT WEBM BUG FIXED, KEN BURNS MOTION THAT UPSCALES BEFORE IT PANS, AUDIO/VIDEO IN THE MEDIA LIBRARY). **ASTRO FORGE MEASURES THE BAND ROW** (CONTENT BOX, COMPARISON MATRIX, DIRECTION/GAP/LANE MEASURES, PER-DEVICE LANE TRACKS, MEASURED-STRUCTURE CHANNEL + VISION VERDICT, BAND-BOX GATE), FOLDS A CARD THAT IS REALLY THE BAND TITLE, CLAIMS A LISTING PAGE BY ITS **TITLE** (NOT ITS SLUG) AND EXPANDS A DAY **RANGE** IN `parseDays()`. **MANAGED SITES HONOUR THE CMS PUBLICATION GATE** (165 — MAINTENANCE/COMING-SOON SHOWS A HOLDING PAGE TO THE PUBLIC WHILE A SIGNED-IN MANAGER SEES THE REAL SITE; `/manage` EMBEDS THE CMS BUNDLE), ECA SWITCHES TO MANAGED, THE BFF FORWARDS AN ALLOWLIST, CAPS A RELAYED CACHE LIFETIME AND STAMPS PROXIED MEDIA URLS WITH THEIR BUILD, AND `/manage` SIGN-IN WORKS BEHIND THE PROXY. RELIABILITY: DEEPSEEK V4.1 FLASH USES `max_completion_tokens` (WITH A 400 SELF-HEAL) ACROSS THE PLUGIN, PRO RESEARCH LADDER, `lib/core` AND DIAGNOSTICS; REMOTE WP RESOLVES PRODUCTS/VARIATIONS BY **SKU**; THE CONSOLE'S **REACT #185** LOOP AND SSE LOSS ARE FIXED; TRANSCRIPT BYTES ARE CACHED; ABILITY REGISTRATION NO LONGER ENUMERATES THE TOOL REGISTRY ON UNRELATED REST ROUTES (**999 FILES / ~56 MB** MEASURED). FORGE-BRIDGE **0.3.4** IS LIVE ON WORDPRESS.ORG (PCP 0/0, 83/83 TESTS). TOOL COUNT: **~360 BASE + ~1,388 PRO (~1,747 TOTAL — UNCHANGED; ZERO PLUGIN-REGISTRY REGISTRATIONS)** — EVERY NEW TOOL IS A `lib/core` CLASS SERVED BY THE PACKAGE REGISTRY (DUAL-LAYER RULE). MODEL CATALOG: v2026.11.03 (UNCHANGED). ADDONS: 33 (UNCHANGED). MEDIA WORKER: 3.4.0. CODING-TIME SKILLS: 85 (13 UPDATED IN PLACE; THREE BUNDLED MIRRORS RE-SYNCED). SECURITY CLASSES: 12. STALE 1.2.22 BUILD ZIPS REMOVED (27 FILES). TWENTY IN-WINDOW `@since` TAGS CORRECTED FROM `1.2.23` TO 1.2.24. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE SKILL RECONCILIATIONS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).


> **NOVEMBER 25, 2026 UPDATE (v1.2.23):** **MACHINE PRINCIPALS** ON THE LARAVEL RUNTIME (PROPOSAL 159 — `nvoos:machine-token` MINTS SCOPED PERSONAL ACCESS TOKENS THAT REFUSE `*`/`ANY`, AN ASSISTANT SCOPE MUST RESOLVE IN THE ISSUING ESTATE, THE OWNER NEEDS `manage_options`, EXPIRY DEFAULTS TO 90 DAYS AND EVERY MINT IS AUDITED; THE ROUTE GUARD IS **DEFAULT-DENY**, APPROVALS LIVE IN `nvoos_approvals`, TOOL-MANIFEST ANNOTATIONS **VETO UNATTENDED USE**, AND THE EXPIRY REPORT GAINS A CHANNEL, A DEDUPE, AN ACKNOWLEDGEMENT AND AN ESCALATION). **ESTATE SCOPE, BUDGETS AND TURN CEILINGS** (152/154 — TENANT COLUMNS ON `nvoos_token_usage`, ITS DAILY ROLLUP, `nvoos_harness_trace_records`, `nvoos_activity_events` AND `nvoos_files`; `nvoos_budgets` + `BudgetGuard` RUN BEFORE THE PROVIDER CALL AT BOTH CHAT ROUTES, THE TEST PROBE AND `AgentNodeRunner` — SPEND IS `SUM(cost)` OVER THE WINDOW, NEVER A COUNTER — AT/OVER THE LIMIT IS **429 `budget_exceeded`** AND AN UNREADABLE STORE IS **503 `budget_unverifiable`**). THE **ROOT SECURITY KEY** BECOMES A REAL SECOND CREDENTIAL (189 — HASHED, `X-Root-Key` OR A 15-MINUTE GRANT, A REFUSAL ANSWERS **423** RATHER THAN 403, EVERY ATTEMPT AUDITED, `nvoos:root-key` AS UNGATED BREAK-GLASS) AND GATES DESTRUCTIVE OPERATOR ACTIONS, THE MACHINE ALLOWLIST AND THE NEW `/ops` **SKILL MANAGER** (SLUGIFIED FOLDERS, RE-RESOLVED TARGETS, CAPPED METADATA, TEMP-WRITE + RENAME, SYMLINKS REFUSED). **STORED FILES GAIN AN IDENTITY** (162 — `nvoos_files` ID/VISIBILITY-AS-A-COLUMN/OWNER/SLUG, ULID BASENAMES, `GET /api/v1/files/{id}` RESOLVED INSIDE THE ESTATE WITH `nosniff` + SANDBOXING CSP; UPLOADS, EVERY IMAGE GENERATOR'S BYTES AND CONTENT/MEDIA LINKS WRITE THROUGH THE REGISTRY). THE **CORE TOOL SURFACE GROWS** (`list_mcp_tools` READS THE LIVE REGISTRY, `mcp_server_info`, `get_system_logs`, `get_site_health`, `create_assistant`/`duplicate_assistant`/`export_assistant`/`import_assistant`, `analyze_image`, AN OKF BUNDLE WRITER BEHIND OPERATOR ROUTES). **PRODUCTION TOOLKIT PARITY** (164) PORTS THE IMAGE AND DOCUMENT FAMILIES AND SIX VIDEO TOOLS ONTO THE MEDIA WORKER; READING THAT ROUTE EXPOSED **FIVE WORKER DEFECTS, ALL FIXED** — `eval?.()` ON FFPROBE OUTPUT (**AN RCE REACHABLE BY UPLOADING A VIDEO**), SHELL STRINGS INTERPOLATING CALLER VALUES, A FORMAT IN THE OUTPUT FILENAME, NO `+faststart` AND KEYFRAME-LANDING TRIMS — PLUS A HOST-SIDE `..` TRAVERSAL THE CHARSET CHECK LET THROUGH. `publish_to_social` DEFAULTS `dry_run` TO TRUE, REFUSES `schedule` OUTRIGHT AND SPENDS ITS APPROVAL TICKET EXACTLY ONCE. **TOOL GOVERNANCE** (160/161) — READINESS TRIAGED IN FOUR BATCHES WITH EVIDENCE ON 66 ROWS, THE HUGGINGFACE DATASET TOOLS SERVED ON EVIDENCE, ONE CANONICAL CAPABILITY-FLAG VOCABULARY WITH A CI GATE, ADDITION-ONLY OVERRIDES, AND THE **NECESSITY GATE SWITCHED ON** WITH APPROVAL TICKETS AND A PRE-APPROVED MEDIA POLICY. THE **WPCS GATE BECOMES A RATCHET** (`.github/phpcs-budget.json` + `bin/phpcs-ratchet.php` — NO SCOPE OVER BUDGET, NO STALE SLACK, NAMED SOURCES WITH THEIR OWN BUDGETS) AFTER THE OLD GATE ALLOWED TEN ERRORS PER CHANGED FILE AGAINST A BASELINE NOTHING MOVED, WHICH IS HOW THE TREE REACHED ~3,000 ERRORS / ~5,700 WARNINGS WHILE EVERY PR REPORTED SUCCESS; THE CANONICAL ENVELOPE CLASS CLOSES TREE-WIDE. TEN DASHBOARDS MERGE INTO **SEVEN** ON BOTH RUNTIMES; SETTINGS-COVERAGE, MEMORY-HEALTH AND ORCHESTRATION-PRESETS PAGES SHIP; EVERY TOOL EXECUTION IS RECORDED IN THE TRACE IN OTel `execute_tool` SHAPE; THE OOS ENGINE'S PHP FLOOR IS MADE HONEST (BRIDGE ON 8.2, PLUGIN ON 8.1). ASTRO FORGE MEASURES (CHROME, NAV TYPE, EYEBROWS, LANES, HOVER, INK BY ROLE, BAND PADDING) WITH TWO DRIFT GATES, CARRIES FLATSOME RULES AND THE SOURCE'S FONTS, PUBLISHES THE ECA SITE WITH LIVE FORMS, AND GATES RETIRED CMSs, HOTLINKS AND GATED SOURCES. COGNITION GAINS HAND-GESTURE INPUT AT 0.4.0; ASTRO-FORGE 0.3.0; FORGE-BRIDGE 0.3.4. TOOL COUNT: **~360 BASE + ~1,388 PRO (~1,747 TOTAL — UNCHANGED; ZERO PLUGIN-REGISTRY REGISTRATIONS)** — THE 62 NEW `lib/core` TOOL CLASSES (3 ABSTRACT) ARE DUAL-LAYER AND DESCRIBED, NOT COUNTED. MODEL CATALOG: v2026.11.03 (UNCHANGED). ADDONS: 33 (UNCHANGED). MEDIA WORKER: 3.4.0. CODING-TIME SKILLS: 85 (18 UPDATED IN PLACE; FIVE BUNDLED MIRRORS RE-SYNCED). SECURITY CLASSES: 12. STALE 1.2.21 BUILD ZIPS REMOVED (30 FILES). TWO IN-WINDOW `@since` TAGS CORRECTED FROM `1.10.0` TO 1.2.23. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE SKILL RECONCILIATIONS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).
> **NOVEMBER 19, 2026 UPDATE (v1.2.22):** **LARAVEL RUNTIME REACHES ADMIN PARITY** (PROPOSAL 149 — TWO-LAYER SINGLE-WRITER SETTINGS WITH OPERATOR/TENANT OWNERSHIP, THE WHOLE WORDPRESS SETTINGS CATALOGUE PORTED, **12 → 21** TOOLKIT MANIFESTS, A RE-TIERED SECURITY TAB (29 OF 74 FIELDS MOVE TO OPERATOR SCOPE, ELEVEN SECTIONS), PLAIN-TEXT SETTINGS DESCRIPTIONS, AND A REAL OPERATOR PANEL: HEALTH PROBES, AUDIT TRAIL, ACCESS TOKENS, ESTATE CREDENTIALS, ISO 27001 ASSET REGISTER, COMPLIANCE EXPORTS, ESTATE SCOPING). **ROUTING TELEMETRY END TO END** (§74–§81 — PER-HOP ATTRIBUTION, RETENTION-BOUNDED METRICS, OTLP/FLAT EXPORT WITH AT-LEAST-ONCE DELIVERY VIA A PER-EVENT ID AND A SCRAPER-READABLE BACKOFF GAUGE; WATERMARK SCHEDULE, BOUNDED RETRY, JITTERED FLEET BACKOFF, GZIP) AND **TOKEN USAGE RECORDED, BOUNDED AND ROLLED UP** BEFORE RETENTION PRUNES IT. **`/ops/models`** SERVES A 251-MODEL / 18-PROVIDER CATALOGUE THAT NOW DRIVES SAME-PROVIDER FALLBACK RETRIES AND PRE-FLIGHT TOKEN LIMITS (THE BUDGET MANAGER HAD NEVER BEEN WIRED). **WORDPRESS SERVES `mcp-ai/v1/org/teams`** AND `/features` CONNECTED-APP DISCOVERY — THE LIVE CONSOLE MANIFEST CLOSES AT `gaps=[]`. **NV oOS WiFi 0.1.0** JOINS AS ADDON 33 WITH A PORTABLE DOMAIN LAYER AND A DOMAIN-PURITY GATE. **QUICKBOOKS** CONNECTS WITH JUST A CLIENT ID (CLEAN-PATH OAUTH CALLBACK, ENCRYPTED ROTATED REFRESH TOKENS, BEARER FIX). THE **AJAX TEST BASE CLASS NOW FAILS ON AN UNBOUND DISPATCH** (260 DEAD DISPATCHES; TWO PRODUCTION DEFECTS FOUND). TOOLCHAIN: ESLINT 9, NODE 18 DROPPED, PATCHED OVERRIDES. TOOL COUNT: **~360 BASE + ~1,388 PRO (~1,747 TOTAL — UNCHANGED; ZERO PLUGIN-REGISTRY REGISTRATIONS)**. SKILLS: 85 (IN-PLACE UPDATES ONLY; 32 DESCRIPTIONS TRIMMED UNDER THE NOW-ENFORCED 46 KB CATALOG BUDGET). ADDONS: **32 → 33**. MODEL CATALOG: v2026.11.03 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.2.20 OOS SET (30 FILES). FOURTEEN IN-WINDOW `@since` TAGS CORRECTED FROM 1.2.23/1.2.24 TO 1.2.22. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE SKILL RECONCILIATIONS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).
> **NOVEMBER 15, 2026 UPDATE (v1.2.21):** **AI-SAFETY HARNESS PORTED TO `lib/core`** (PROPOSAL 090-K — RETRIEVAL, CITATION VERIFIER, REASONING TRACE, SELF-REFINE LOOP + TRACE STORE, SCORED TOOL ROUTER WITH RRF FUSION, OUTPUT GUARDRAIL, GUARDRAIL PROMPT/BLOCK POLICY; WIRED INTO THE WORDPRESS CHAT PATH; FOUR LIVE DEFECTS FIXED). **TOOL REGISTRATION DERIVES FROM A 223-CLASS READINESS MANIFEST** (090-M + A `Tool Readiness` CI AUDITOR; CLOSES AN ALLOWLIST STUCK AT 55/223 AND NINETEEN PROMPT-BUILDER STAND-INS SHARING A REAL SLUG). **AI-SAFETY DEFAULTS** (`pii_filter` + `prompt_injection_detector` LOG MODE ON; OUTPUT GUARD / NECESSITY GATE / SCORED ROUTER OFF BY DECISION), A **27-SIGNAL SHARED POSTURE CATALOGUE**, AND A SERVER-SIDE `system_prompt` ON BOTH CHAT PATHS. **LARAVEL RUNTIME CLOSES THE REMAINING CONSOLE SURFACES** (WORKFLOW ENGINE + TRIGGERS, SHARED MCP HANDSHAKE/OAUTH/ENVELOPE + MCP APPS, SEALED-CREDENTIAL REMOTE SITES + QUICKBOOKS ONLINE MCP, COMMAND CENTRE TELEMETRY, TOKEN MANAGER, SLASH COMMANDS, AGENT-SKILLS CATALOGUE, OKF DRAWER, ENDPOINT-AVAILABILITY CONTRACT). **THIRTEEN CLASSROOM/ECA PORTS** + `generate_email_template` / `scope_memory` / `list_prompt_cues` / `enable_reasoning_mode` (CORE REGISTRY ONLY — BASE/PRO COUNTS UNCHANGED). **PSR-12 GATE OVER `lib/core`** (533-FILE REFORMAT; 799 FILES 0 ERRORS / 0 WARNINGS). **FORGE**: `forge materialize`, `content.snapshot` OUTAGE NET, PROXY TIMEOUT + RFC 9110 504/502 WITH A DIRECT FORMS FALLBACK (TURNSTILE, CLOCK TOLERANCE, PROXY-AWARE THROTTLE), HOST-RELATIVE LINKS, FILL-IMAGE GEOMETRY, THE JAYAINC WAVE. **MODEL DEFAULTS** REPLACED (RETIRED `gemini-2.0-*` → `gemini-3.8-flash`/`-live`, `gemini-3.5-flash-lite`, `gemini-nano-banana-2.1`; CATALOG UNCHANGED). TOOL COUNT: **~360 BASE + ~1,388 PRO (~1,747 TOTAL — UNCHANGED; ZERO PLUGIN-REGISTRY REGISTRATIONS)**. SKILLS: 85 (IN-PLACE UPDATES ONLY). ADDONS: 32 (UNCHANGED). MODEL CATALOG: v2026.11.03 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.2.19 OOS SET (30 FILES). NPM: THE REPUBLISH FOR THREE DRIFTED PACKAGES RETURNED `E404` (TOKEN PERMISSION); TRACKED AS OI-11. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE SKILL RECONCILIATIONS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).
> **NOVEMBER 13, 2026 UPDATE (v1.2.20):** **GENERATIVE-MEDIA CAPABILITY REGISTRY** (PROPOSAL 141 — A VALIDATED 12-MODEL `media-model-catalog.json` DRIVES THE SORA/VeO/OMNI/HIGGSFIELD SCHEMA ENUMS; **+2 BASE TOOLS** `media_model_capabilities` AND `enhance_media_prompt`). THE **PRO TOOLKIT ENGINE BECOMES MANIFEST-DRIVEN** (090-B — COMMERCE/DOCUMENTS MANIFESTS, `nvoos_toolkit_records`, IDENTICAL WORDPRESS/LARAVEL `mcp-ai-pro/v1/toolkit-manifests` ENVELOPES, CONSOLE CATALOGUE/SETTINGS/ENTITY/DASHBOARD/RESEARCH SCREENS, PREVIEWED BULK IMPORT). **COMMERCIAL ENTITLEMENT + A DENY-ONLY READ-ONLY PROFILE** (090-b 5.1–5.4 — `ProPlanCatalog`, `LicensedProEntitlement`, `X-WP-Nonce` → `X-CSRF-TOKEN`, `ReadOnlyToolGuard`). THE **LARAVEL RUNTIME REACHES PARITY** (090-b/f/g — ADMIN SURFACES, WP-ROLE AUTHORIZATION, PROFESSION CATALOGUE + CACHE, TEAMS, CONTENT STORE, PROJECT-MANAGEMENT WRITES, SHARED PAPER STORE, EIGHT MISSING TABLES AS MIGRATIONS). **OKF** PARSER/READER CORPORA + CONCEPT-RELATIVE LINKS + BOM STRIP; **EZUITE/FLOWHUB/SHOPIFY CCT** FIELD SYNC HEALED; **ICS** GATES ON THE SIDECAR. APP-SIDE: **SERVICE EXCHANGE**, **COGNITION 0.4.0**, **ASTRO FORGE FIDELITY WAVE**. TOOL COUNT: **~360 BASE + ~1,388 PRO (~1,747 TOTAL — +2 BASE)**. SKILLS: 85 (83 → 85 IN-WINDOW). ADDONS: 32 (UNCHANGED). MODEL CATALOG: v2026.11.03 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.2.18 OOS SET (30 FILES). UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + THE README REPO MAP + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE IN-WINDOW SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).
> **NOVEMBER 11, 2026 UPDATE (v1.2.19):** **SECURITY HARDENING** — ONE CANONICAL **CLIENT-IP RESOLVER** BEHIND THE NEW `wp_mcp_ai_trusted_proxies` FILTER (17 DUPLICATED IMPLEMENTATIONS COLLAPSED, `X-Forwarded-For` SPOOFING CLOSED ACROSS IP ALLOW/DENY CHECKS, PER-IP RATE LIMITS AND AUDIT-LOG IPS; `HTTP_CLIENT_IP` NO LONGER READ), **PUBLIC WRITE ROUTES MUST AUTHORIZE THEIR TARGET** (WORKFLOW-TRIGGER WEBHOOK FAILS CLOSED WITH NO SIGNING SECRET, OUTBOUND BOOKING REJECTS UNPUBLISHED LINKS, AND A REPO-WIDE CI GATE REVIEWS EVERY `__return_true` WRITE ROUTE), AND `nvoos-forge-bridge` **0.3.1** FROM THE WORDPRESS.ORG T2 REVIEW. **SPDX LICENCE HEADERS ON EVERY SOURCE FILE** WITH A CI **LICENCE-BOUNDARY GATE** (`includes/` GPL, `lib/core` MIT, THE PRO TREE PROPRIETARY) — GITHUB SOURCE ZIPS NO LONGER SHIP THE PROPRIETARY TREE. **ASTRO FORGE MANAGED TIER + VENDOR-AGNOSTIC BAND EXTRACTION** (PROPOSALS 135–137) AND A MANAGED DEPLOY TREE THAT SHIPS ITS RUNTIME DEPENDENCIES BEHIND A BLOCKING BOOT GATE; NEW **`nvoos-forge-deploy`** CODING-TIME SKILL. **EZUITE INVENTORY CCT** GAINS `printing_name`/`group_name`/`remark`. VENDORED PRO DEPS REFRESHED (ics, mailparser, sharp, validator); `isomorphic-git` PINNED PAST TWO ADVISORIES. TOOL COUNT: **~358 BASE + ~1,388 PRO (~1,745 TOTAL — UNCHANGED)**. SKILLS: 82 → 83 (+`nvoos-forge-deploy`). ADDONS: 32 (UNCHANGED). MODEL CATALOG: v2026.11.03 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.2.17 OOS SET (30 FILES) + THE SUPERSEDED `nvoos-forge-bridge-v0.3.0.zip`. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + THE README REPO MAP + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE IN-WINDOW SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).

> **NOVEMBER 08, 2026 UPDATE (v1.2.18):** **PHP 8.1 BASELINE** (UP FROM 7.4 — HEADER, README.TXT, THE NEW `WP_MCP_AI_MIN_PHP` GUARD, COMPOSER.JSON, SITE HEALTH, DOCS) + **`lib/core` TYPED TO PHPSTAN LEVEL 8** (399 → 0 FINDINGS) + THE **TOOL-SCHEMA CONTRACT CI GATE** (446 TOOLS). **PACKAGING PARITY** — THE COMBINED BUILD NOW SHIPS `lib/` (THE EXTRACTED OOS ENGINE CAN BOOT) AND GITHUB'S "DOWNLOAD ZIP" NOW DROPS EXACTLY THE SAME TRACKED FILES (0 DIVERGENCE). **PROPOSAL 129** — OUTREACH & CRM ADMISSIBILITY (**+10 PRO TOOLS**: PRE-SEND GATE, DELIVERABILITY/WARMUP, RFC 8058 UNSUBSCRIBE + SIGNED ROUTE, OPT-OUT DETECTION, A 13-SIGNAL STORE, AGENT-OUTPUT GUARD, SEQUENCE PRESETS, HELD-MAIL REVIEW). **ASTRO FORGE DESIGN REBUILD** (PROPOSAL 114 — VOCABULARY LEARNING, VISION-VERIFIED REBUILD COMPARISON, SECTION/BAND FACTS, A11Y + TOKEN-DRIFT GATES, FORM BRIDGE + REDIRECTS; `nvoos-forge-bridge` → 0.3.0) + THE SHARED `nvoos-design-import` 0.1.0 PACKAGE. **SUB-PROJECTS** — NEW **QUICKBOOKS DESKTOP MCP** (PROPOSAL 113) + THE **COGNITION MEMORY LAYER** (HYBRID RETRIEVAL + SAFETY GATES). **GATEWAY 0.3.2** + CLAUDE GATEWAY PLUGIN 0.1.1 + `MCP_AI_ENV_FILE`; THE SHIPPED **PROFESSION KNOWLEDGE BASE IS CI-ENFORCED** (#7487). TOOL COUNT: **~358 BASE + ~1,388 PRO (~1,745 TOTAL — +10 PRO)**. SKILLS: 81 → 82 (+`mcp-ai-wpoos-qb-desktop`). ADDONS: 32 (UNCHANGED). **PHP FLOOR: 7.4 → 8.1.** STALE BUILD ZIPS REMOVED: THE 1.2.16 OOS SET (30 FILES — 6 ROOT + 3 SHA256 + 2 OPTIONAL + 19 TOOLKIT) + THE SUPERSEDED ROOT ASTRO-BRIDGE V1.1.1 ZIP. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `AGENTS.md`/copilot-instructions + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE IN-WINDOW SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE KB FACTS (CANONICAL + MIRRORS).

> **NOVEMBER 04, 2026 UPDATE (v1.2.17):** ASTRO STOREFRONT CONTENT & CHECKOUT WAVE (PROPOSALS 104–108 — RUNTIME HARDENING + TAG-BASED CACHE PURGE, BRIDGE THEME POLICY + VARIANTS + CMS CONTENT, THE `content_*` MCP SLICE + PAGES/POSTS WORKBENCH, THE Q6 COMPONENT LIBRARY, WOO CHECKOUT/CART HARDENING) + **EMBEDDED CHECKOUT** (PROPOSAL 110 — FIVE BRIDGE ROUTES, STRIPE ELEMENTS BEHIND A PER-DOCUMENT CSP SCOPE, TYPED 502S, IN-PROCESS STORE API DISPATCH) + **NATIVE→WOO MIGRATION** (PROPOSAL 112 — WOO-OWNED CATALOG, `migrate-native` CLI). **SUB-PROJECTS** — COGNITION DOCUMENT OCR (PROPOSAL 109 — PDF/TIFF/IMAGE, HOCR/ALTO WORD BOXES, PDFIUM BUNDLES) + DEEPSEEK-OCR TIER (PROPOSAL 111); BRIDGE 1.1.3, STOREFRONT 0.4.2. **MODEL CATALOG (#7416/#7417/#7440)** — V2026.11.03, 251 MODELS, 18 PROVIDERS (`gpt-6.1-sol` DEFAULTS, GPT-4.1 FAMILY DEPRECATING). **GATEWAY 0.3.1** (#7420 — PORTAL-SCAN ANNOTATION NORMALIZATION) + **NEW ADDON `claude-gateway-plugin` 0.1.0** (#7444/#7445). **PRO SCHEDULE MANAGER** — RUNS & REPORTS + FLEET CARD (#7411/#7412). TOOL COUNT: **~358 BASE + ~1,378 PRO (~1,735 TOTAL — UNCHANGED)**. SKILLS: 81 (IN-PLACE UPDATES ONLY). ADDONS: 31 → 32. STALE BUILD ZIPS REMOVED: THE 1.2.15 OOS SET (30 FILES — 9 + 2 + 19) + THE SUPERSEDED ASTRO-BRIDGE ZIPS (4 FILES). UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE IN-WINDOW SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER + THE PROPOSALS-README 093/094/098–107/109–112 REGISTRATION.

> **NOVEMBER 02, 2026 UPDATE (v1.2.16):** DEEP-RESEARCH RELIABILITY PASS (#7376/#7377/#7384 — VALIDATION GATE, MEASURABLE DEPTH, STAGED EVIDENCE, RICHER DIAGNOSTICS) + **THREE NEW BASE TOOLS** (`research_status`/`research_result`/`research_cancel`) + THE NEW `deep_research_model` SETTING. **ABILITIES BRIDGE (#7383)** — OFFICIAL MCP ADAPTER INTEROP (RAW `WP_Error` PASSTHROUGH, PESSIMISTIC DESTRUCTIVE HINTS). **GATEWAY OAUTH/ChatGPT GO-LIVE (#7371–#7375)** — PROPOSAL 099 PHASES 0–4 LIVE (`GATEWAY_OAUTH_DEFAULT_SITES`, UNDERSCORE TOOL NAMES), **GATEWAY 0.3.0** (#7381 — OPENAI CHALLENGE ROUTE), **NEW ADDON `chatgpt-gateway-plugin` 0.1.0** (PROPOSAL 101), CHATGPT-PLUGIN → 0.2.0 (#7379). **SUB-PROJECTS** — DICTATE → **NV OOS COGNITION V0.3.0** (#7387, FIRST-PARTY CONSOLE WINDOW + ON-DEVICE SCREEN OCR #7380/#7386), FORGE BRIDGE WP.ORG PRE-SUBMISSION (#7388 — PLUGIN CHECK 0/0) + FORGE NPM 0.1.1 (#7391). **DEPENDENCIES (#7367)** — GLOB 9/11/13 → 14.0.2 SCOPED OVERRIDES (GHSA-3G3M-2FJR-6PW4). TOOL COUNT: **~358 BASE + ~1,378 PRO (~1,735 TOTAL — +3 BASE)**. SKILLS: 81 (IN-PLACE UPDATES ONLY; THE ZED 50 KB CATALOG-DESCRIPTION BUDGET FIXED, #7378). ADDONS: 30 → 31. STALE BUILD ZIPS REMOVED: THE 1.2.14 OOS SET (30 FILES — 9 + 2 + 19). UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE PLUGIN SKILL COPIES + RELEASE-NOTES + THE IN-WINDOW SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER (THE PROPOSALS-README 100/101/102/103 REGISTRATION STAYS DEFERRED — THE SHARED FILE CARRIES ANOTHER AGENT'S STAGED 097 EDITS).

> **OCTOBER 24, 2026 UPDATE (v1.2.11):** VELOCITY CACHING LAYERS + REST CACHE OPT-IN, SSE LONG-RUN OFFLOAD (PHASE 4B), COMPLETE CONSOLE LOGIN/SIGN-OUT, AND A CONSOLE-WIDE FIX WAVE. **CACHING (#7197)** — BOTH VELOCITY APPS GAIN THE FULL CACHING CONTRACT (`NO-CACHE` + ETAG INDEX, IMMUTABLE HASHED ASSETS, GZIP/BROTLI, DEFAULT-DENY PROXY MICRO-CACHE WITH `NVOOS_PROXY_CACHE` KNOBS); `GET /mcp-ai/v1/features` OPTS INTO A 60 S SHARED CACHE VIA THE NEW `WP_MCP_AI_REST_Cache_Control` (AUTHENTICATED NO-CACHE INJECTION OPT-OUT ONLY FOR EXPLICITLY PUBLIC RESPONSES). **SSE OFFLOAD (#7199, PHASE 4B)** — LONG AGENTIC TURNS HAND TO THE JOB QUEUE (`WP_MCP_AI_Chat_Stream_Offload_Worker`, `chat_stream_continuation`) WITH A `job_offload` EVENT; THE CONTINUATION SNAPSHOT ROUND-TRIP EXTENDED; TERMINAL FAILURES RECORD + THROW (QUEUE ROW `FAILED`). **CONSOLE LOGIN (#7190/#7192/#7196)** — BRANDED IN-APP SIGN-IN (WP-LOGIN FORM REPLAY), GLOBAL 401/403 SESSION-EXPIRY GATE, WORKING SIGN-OUT (`&#038;` NONCE FORM). **FIXES (#7189/#7191/#7193/#7196/#7201/#7200/#7202)** — FRONT-END REST BRIDGE PROVIDERS (EAGER-REQUIRE + LAZY `load_provider()` SEAM, 501 `WP_Error` BRANCHES), PROFESSION BALLOONING (COUNTS-CACHE INVALIDATION + SLUG-MATCH SEEDER DEDUPE), DASHBOARDS `DISABLED` MAP + SECURITY CENTER STRUCTURED UI + WORKFLOW NODE EDITOR, THE COMMAND-CENTER 500 (STATIC `$this` FATAL), CONTINUATION NULL-SAFETY, AND CONSOLE MOBILE GUTTERS/DOCK. **DEPENDENCIES (#7195)** — VITEST-MOCKER/DOM PURIFY 3.4.17/SHARP/IP-ADDRESS/VITE 6.4.4/ESBUILD ACROSS 21 TREES (67 OF 74 ALERTS); TRACKED BUNDLES REBUILT. **DOCS (#7203)** — PROPOSAL 086 (CHAT FRONTEND TRANSPORT ABSTRACTION, BYOK). **SUB-PROJECTS (#7198/#7191)** — NV OOS-CONTENT-GRAPH 1.0.12 UPLOAD PREP; CG-AI-PLATFORM PROFESSION MIRROR + V2.0.0 ZIP. TOOL COUNT UNCHANGED: ~355 BASE + ~1,377 PRO (~1,731 TOTAL). CODING-TIME SKILLS: 76 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.2.9 OOS SET (30 FILES) + THE SUPERSEDED CONTENT-GRAPH V1.0.11 ZIP. UPDATED DOCS: THE PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-spa-ui`/`mcp-ai-wpoos-dependabot-loop`/`mcp-ai-wpoos-spa-rest-contract`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-wporg-submission`/`mcp-ai-wpoos-content-graph-spa`/`mcp-ai-wpoos-checkout-integration`/`mcp-ai-schedule-anything-ops`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/project/proposals/README.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 23, 2026 UPDATE (v1.2.10):** CONSOLE MIGRATION PHASE 5B–5D + CONSOLE POLISH, CRASH FIXES, THE SERVER TRANSCRIPT-STORAGE METER, AND A DEPENDENCY ADVISORY SWEEP. **PHASE 5B–5D (#7180, PROPOSAL 084)** — THE ORPHANED `WP_MCP_AI_REST_Cost_Manager` + `WP_MCP_AI_REST_Analytics_Manager` CONTROLLERS NOW REGISTER IN `includes/bootstrap/loader.php` AND POWER THE REAL ANALYTICS PAGE (`mcp-ai/v1/cost` + `/analytics`); THE UNIFIED BLUEPRINTS PAGE BRIDGES BEHIND `GET /mcp-ai-pro/v1/blueprints` AS A SEARCHABLE INSTALL CATALOGUE; THE AGENT COMMAND CENTER ABSORBS INTO THE CONSOLE DASHBOARD — PLUS THE SEMANTIC `DataTable`, STANDARDIZED BUTTONS, AND THE GROUPED COLLAPSIBLE SIDEBAR. **CRASH FIXES (#7184)** — THE BLUEPRINTS 500 (ADMIN-CONTEXT CLASS GATING — THE CLASS NOW LOADS UNCONDITIONALLY, ONLY `init()` STAYS `is_admin()`), REACT ERROR #310 ON FOUR PAGES (PERMANENT `react-hooks/rules-of-hooks` ESLINT GATE, 21 LATENT VIOLATIONS), THE SETTINGS PAGE (SECTION CARDS, CROSS-TAB SEARCH, STICKY SAVE), AND THE CHAT DOCK UX. **STORAGE METER (#7185)** — `WP_MCP_AI_Transcript_Repository::get_storage_bytes()` + `storage_bytes` ON THE `/chat-transcripts` ENVELOPE REPLACE THE ALWAYS-`0 KB` LOCALSTORAGE METER. **ADVISORIES (#7186)** — MARKDOWN-IT 14.3.3, `@modelcontextprotocol/sdk` 1.32.0, LAUNCH-EDITOR 2.14.2 (14 OF 16 ALERTS). **BUILD (#7182/#7181)** — FULL TRACKED-BUNDLE REBUILD (16 FILES) + STANDALONE SPA ENDPOINT SYNC. **DOCS (#7183/#7178)** — REBUILD DISCIPLINE IN THE SPA-UI/DEPENDABOT SKILLS; THE CLOUDWAYS ANTI-BOT PROTECTION PLAYBOOK. TOOL COUNT UNCHANGED: ~355 BASE + ~1,377 PRO (~1,731 TOTAL). CODING-TIME SKILLS: 76 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.2.8 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-spa-ui`/`mcp-ai-wpoos-dependabot-loop`/`mcp-ai-wpoos-spa-rest-contract`/`mcp-ai-wpoos-test-suite`/`mcp-ai-schedule-anything-ops`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/project/proposals/README.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 22, 2026 UPDATE (v1.2.9):** COMPLETE CONSOLE APP + ADMIN-SURFACE CONSOLE MIGRATION, SCHEDULE ANYTHING FULL VISIBILITY, AND NEW SETTINGS/FEATURES REST ROUTES. **CONSOLE APP (PROPOSAL 083, #7150/#7154)** — A DEDICATED CLOUDWAYS VELOCITY APP (`examples/nvoos-complete-velocity/`) WITH A SA-FORMAT SHELL, DASHBOARD HOME, AND A PERSISTENT CHAT DOCK. **CONSOLE MIGRATION (PROPOSAL 084, #7164/#7166)** — PHASES 0–4D: FEATURE-GATED NAV, A SCHEMA-DRIVEN SETTINGS ENGINE, OPS/DIAGNOSTICS/TOKEN-MANAGER PAGES, SCHEDULE MANAGER + WORKFLOW BUILDER, RECORDS/DASHBOARDS/CALENDAR/F&B/CHANNELS/MEDIA-OPS PAGES, AND **NINE REST CONTRACT PARITY FIXES**. **SCHEDULE ANYTHING (#7147, PLATFORM 0.1.1 → 0.1.2)** — THE LIVE `sa-tools` REGISTRY ROUTE, TOOLKIT ENTITLEMENTS, IDEMPOTENT TOGGLES. **NEW BASE ROUTES (#7157/#7164)** — `GET/POST /mcp-ai/v1/settings`, `/features`, `/teams`, AND THE SETTINGS SCHEMA/VALUES PAIR. **DEBUG-LOG GATE (#7161)** — `enable_debug_logging` OPT-IN. **MEMORY-GRAPH SEAMS (#7145)** — PROVENANCE + RRF BRIDGES. **RELIABILITY (#7174/#7176/#7163)** — `rest_console_bridges` REGISTRY FIX, `/schedules/selectable` COLLISION FIX, TOOLKIT-GATED DASHBOARDS, LOADING STATES. **BUILD (#7168/#7167/#7175)** — PRO ZIP STOPS SHIPPING ROOT `examples/` (−5.4 MB); VITE/HONO/FOLLOW-REDIRECTS ADVISORIES CLOSED. TOOL COUNT UNCHANGED: ~355 BASE + ~1,377 PRO (~1,731 TOTAL). CODING-TIME SKILLS: 75 → 76 (+`mcp-ai-wpoos-spa-rest-contract`). STALE BUILD ZIPS REMOVED: THE 1.2.7 OOS SET (30 FILES) + THE SUPERSEDED SA PLATFORM V0.1.1 ZIP. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-spa-ui`/`mcp-ai-wpoos-spa-rest-contract`/`mcp-ai-schedule-anything-ops`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/project/proposals/README.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 19, 2026 UPDATE (v1.2.8):** SCHEDULE ANYTHING PRESETS/TOOLKITS API + SINGLE-SITE MODE, F&B INGEST × MEDIA-WORKER OFFLOAD, AND MCP OAUTH HARDENING. **SCHEDULE ANYTHING (#7124/#7134, PROPOSALS 081/082)** — FOUR `mcp-ai-pro/v1` ROUTES (TOOLKITS LIST/TOGGLE WITH SERVER-SIDE TIER ENTITLEMENTS, PRESETS CATALOGUE, IDEMPOTENT INSTALL) + SCHEDULE-RECORD REDACTION; THE PLATFORM PLUGIN (0.1.0 → 0.1.1) RUNS SINGLE-SITE SOLE-TENANT MODE. **F&B OFFLOAD (#7114, PROPOSAL 079 + APPENDIX B)** — THE WORKER'S `POST /api/ingest/parse` MATRIX-CONTRACT ENDPOINT + HARDENED `/api/image/batch`, A SIDECAR-FIRST CASCADE SEAM, AND AN OPT-IN VISION OCR RUNG. **OAUTH HARDENING (#7133)** — RFC 9700 EXACT-STRING REDIRECT MATCHING, CONSENT PAGE, SCOPE VALIDATION (PRO + CG PRO MIRROR). **WP-CLI (#7135)** — CANONICAL 40-TOOLKIT SETTINGS MAP, GATED MUTATIONS, AND NEW `foundry`/`para`/`qms`/`mcp-app`/`fnb` COMMANDS. **COMPOSER (PROPOSAL 080, #7113/#7116/#7118–#7120)** — AUTO-GROW, DRAG-RESIZE, KEYBOARD REFLOW, COLLAPSIBLE TOOLBAR. **GMAIL (#7110)** — BODY HYDRATION + ATTACHMENT TEXT. **F&B FIXES (#7108–#7112)** — SERIAL-DATE TRENDS, RESUME/RETRY, `table_map` TRUST ORDER. **DICTATION (#7122/#7123/#7137)** — MACOS BOOT-SMOKE + UNIVERSAL BUILDS. **VELOCITY APP (#7125/#7126/#7131)** + **REQUIRES PLUGINS HEADER DROP (#7132)**. **DEPENDENCY (#7106)** — HANDLEBARS → 4.7.10. TOOL COUNT UNCHANGED: ~355 BASE + ~1,377 PRO (~1,731 TOTAL). CODING-TIME SKILLS: 74 → 75 (+`mcp-ai-schedule-anything-ops`). STALE BUILD ZIPS REMOVED: THE 1.2.6 OOS SET (30 FILES) + THE SUPERSEDED SA PLATFORM V0.1.0 ZIP. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-schedule-anything-ops`/`mcp-ai-wpoos-dictation-app`/`mcp-ai-wpoos-toolkit-audit`/`mcp-ai-wpoos-toolkit-ingestion`/`mcp-ai-wpoos-toolkit-universalisation`/`mcp-ai-wpoos-test-suite` SKILLS + `ADDON_INVENTORY.md` + `docs/project/proposals/README.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 17, 2026 UPDATE (v1.2.7):** F&B UNIVERSALISATION + OPEN-FORMAT INGESTION, SINHALA TTS, AND THE PRO SPA MULTI-PAGE EXPANSION. **F&B UNIVERSALISATION (PRS #7094–#7096, PROPOSAL 078)** — THE FOOD & BEVERAGE TOOLKIT MOVES FROM A SINGLE-TENANT DEMO TO A UNIVERSAL PRODUCT: `WP_MCP_AI_Fnb_Tenant_Profile` DE-COUPLES CURRENCY (CANONICAL NEUTRAL KEYS + LEGACY `*_lkr` ALIASES), `render()` DE-VENUES BOTH ASSISTANT SURFACES, A UNIVERSAL SINGLE-FOLDER INGESTOR SCORES DRIVE FILES TO TABLE ROLES (MULTI-FORMAT CSV/TSV/JSON/JSONL/XLSX/ODS/PDF/PHOTO), AND A DOMPDF-FIRST `fnb_export_report` (+1 PRO) EXPORTS CLIENT REPORTS. **SINHALA TTS (#7099)** — `generate_sinhala_speech` (+1 BASE) VIA SPEECHGEN `si-LK` / HUGGING FACE MMS / CUSTOM WEBHOOK. **PRO SPA (#7078–#7080)** — DOCS HUB / MEDIA STUDIO / DOCUMENT EDITOR PAGES IN SANDBOXED IFRAMES + HEADLESS CREDENTIAL AUTH (#7085) + KEEP-ALIVE HUB TABS (#7075) + SURFACE-RESOLUTION FIX (#7076). **SCHEMA HARDENING (#7087/#7100/#7104)** — BOOLEAN `required` HOISTED + EMPTY `properties` AS `{}` (DEEPSEEK 400s). **GOOGLE WORKSPACE (#7097/#7101/#7105)** — CREDENTIAL UNIFICATION + NATIVE SHEETS READS. **F&B RELIABILITY (#7091–#7093, #7102, #7103)**. **DEPENDENCY (#7074)** — MCP GATEWAY SDK → 1.31.0. TOOL COUNT: ~355 BASE + ~1,377 PRO (~1,731 TOTAL; +1 BASE +1 PRO). CODING-TIME SKILLS: 73 → 74. STALE BUILD ZIPS REMOVED: THE 1.2.5 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + `.github/copilot-instructions.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-toolkit-ingestion`/`mcp-ai-wpoos-toolkit-universalisation`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 11, 2026 UPDATE (v1.2.4):** MCP CLIENT-QUIRK HARDENING, CHART RECIPES, MODEL FOUNDRY PHASE 1 & THE CONTENT GRAPH SPA PAGE. **MCP HARDENING (PR #7007, PROPOSAL 066)** — EVERY ADVERTISED `tools/list` SCHEMA CARRIES A ROOT `type: object` AND HAZARDOUS SCHEMAS ARE SKIPPED-WITH-REASON VIA THE NEW `WP_MCP_AI_Tool_Schema_Auditor` (BRACKETED PROPERTY NAMES, >20 KB SCHEMAS, ROOT COMBINATORS, >64-CHAR SLUGS); `nvoos_get_profile` ATTACHES `structuredContent` WHENEVER ITS `outputSchema` IS ADVERTISED; THE REGISTRY FIRES `wp_mcp_ai_mcp_tools_list_changed` BACKING `listChanged`; PRO MCP DISCOVERY CACHES RESPECT SERVER `ttlMs`; CG-AI MIRROR PORTED. **CHART RECIPES (PRS #7003, #7005)** — FENCED `nvoos-chart` JSON RENDERS AS HTML/CSS CHARTS ON ALL THREE CHAT SURFACES (29 TYPES; SANITISATION BY CONSTRUCTION; RESOURCE CAPS; GROUPED-BAR FIX) + **+1 BASE TOOL `create_chart_fence`** + THE `design-chart-recipes` SKILL. **MODEL FOUNDRY PHASE 1 (PR #7008, PROPOSAL 067)** — **+3 PRO TOOLS** (`export_trajectory_corpus`/`export_preference_pairs`/`export_plugin_docs_corpus`) BEHIND THE CONSENT FAIL-CLOSED CORPUS GOVERNANCE ENGINE (CAPS → EXACT → FUZZY → OPT-IN SEMANTIC DEDUP → PII SCRUB → DETERMINISTIC HOLDOUT SPLIT → R12 PROVENANCE → GUARDED SHARDED WRITE). **CONTENT GRAPH SPA PAGE (PR #6998)** — `#/knowledge-graph` IN THE PRO SPA + STANDALONE APP; THE CG PLUGIN GAINS `GET /graph/visual-config` + ASSISTANT-CREDENTIAL READ AUTH (SUB-PROJECT TRACK). **STANDALONE SPA HARDENING (PRS #6999/#7000/#7002/#7004/#7006)** — PROXY RE-SCOPED LOGIN, JQUERY `ajaxPrefilter` AUTH, SHEBANG + ERROR LOGGING, NOSNIFF + RAMPED HSTS (#7009). **F&B TOGGLE RESTORED (#7010)**. TOOL COUNT: ~354 BASE + ~1,342 PRO (~1,696 TOTAL; +1 BASE +3 PRO). CODING-TIME SKILLS: 66 → 69. USER-DIRECTED PARTIAL `@since` RECONCILIATION (THE LITERAL `2.x.0` PLACEHOLDER FAMILY + NEW-FILE TAGS CORRECTED TO SHIPPED VERSIONS, BLAME-VERIFIED; THE HISTORICAL OI-1 BACKLOG STAYS PARKED). STALE BUILD ZIPS REMOVED: THE 1.2.2 OOS ROOT SET (6 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `FOR_REVIEWERS.md` + `.context/*` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + `.github/copilot-instructions.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-spa-ui`/`mcp-ai-wpoos-content-graph-spa`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 10, 2026 UPDATE (v1.2.3):** CORS SAME-ORIGIN ENFORCEMENT, STANDALONE SPA WORDPRESS LOGIN & SPA REST AUTH FIXES. **CORS GUARD (PR #6986)** — WORDPRESS CORE `rest_send_cors_headers` REFLECTS ANY ORIGIN BACK WITH CREDENTIALS ON EVERY REST RESPONSE, SILENTLY NO-OP'ING THE "SAME ORIGIN" SETTING; THE NEW 12TH SECURITY CLASS `WP_MCP_AI_CORS_Guard` (PRIORITY 20) REPLACES THE REFLECTION IN `site` MODE (EXACT-ALLOWLISTED ORIGINS ECHOED WITH CREDENTIALS — SITE ORIGIN + THE NEW `cors_allowed_origins` SETTING + THE `wp_mcp_ai_cors_allowed_origins` FILTER; EVERYTHING ELSE GETS THE SITE ORIGIN WITH CREDENTIALS OFF; `star` UNCHANGED; SCOPE `/mcp-ai/v1` BY DEFAULT, WIDEN VIA `wp_mcp_ai_cors_guard_route_prefixes`). **WORDPRESS LOGIN FOR THE STANDALONE SPA (PR #6993, PROPOSAL 064)** — A FOURTH AUTH MODE VIA AN APPLICATION PASSWORD (BASIC AUTH OVER REST; `wp/v2/users/me?context=edit` VALIDATION; THE REAL USER + CAPABILITIES MOUNTED — FULL ADMIN SURFACE WITH REAL SERVER-SIDE ENFORCEMENT; THE BASIC HEADER ATTACHED ONLY TO THE CONFIGURED SITE ORIGIN). **FIXED** — THE OOS SSE STREAM'S MISSING CORS HEADERS (EVERY CROSS-ORIGIN BROWSER CHAT STREAM WAS BLOCKED — `emit_stream_cors_headers()` FROM THE WP ADAPTER; `lib/core` STAYS FRAMEWORK-AGNOSTIC) (#6993); TRANSCRIPTS/APPROVALS ACCEPT A PURE ASSISTANT CREDENTIAL (READS SCOPED TO THE ISSUING ASSISTANT; `approve`/`deny` STAY `manage_options`-ONLY) + THE SESSION NONCE RE-BINDS THE AUTH COOKIE BEFORE MINTING (#6990 — CLOSES #6987, #6985); PRO SCHEDULE MANAGER MULTI-RECIPIENT `notify_email` (COMMA/SPACE/SEMICOLON LISTS, PER-ADDRESS VALIDATION — #6991, CLOSES #6642; THE TOOL-STATUS CRM SLUGS + PAGINATION FIXTURE FIX FOLD IN); THE SPA'S COOKIE-MODE PROXY DETECTION + JSON GUARDS, ZERO-DEPENDENCY `scripts/serve.mjs` PRODUCTION PROXY, AND `React.lazy` CHUNK SPLITTING (ENTRY 501 KB → 196 KB MINIFIED) (#6994); `.env` LOADING WITH SHELL > `.env` > DOCKER-DEFAULT PRECEDENCE (#6996); THREE NPM PACKAGE DISTS WERE INVALID ESM — ALL 23 REBUILT + `examples/nvoos-vite-demo/` (#6984; THE ALPHA.4 PUBLISHES DEFERRED PENDING NPM AUTH). **DOCS** — THE CORS/VELOCITY DEPLOYMENT GUIDE (#6989) + THE OPEN-ISSUES TRIAGE SNAPSHOT (#6992). **BUILD** — SPA-STANDALONE `git init -b main` (#6988) + THE DEPLOY TREE UNDER `examples/` (#6995). TOOL COUNT: ~353 BASE + ~1,339 PRO (~1,692 TOTAL; UNCHANGED — ZERO REGISTRY DIFF). MODEL CATALOG: v2026.10.03 (UNCHANGED; 18 PROVIDERS). SECURITY CLASSES: 11 → 12. STALE BUILD ZIPS REMOVED: THE 1.2.1 OOS SET (30 FILES) WITH THE `blueprints/ollama-demo.json` URL CARRIED TO THE COMPLETE-1.2.2 ZIP. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSAL 064 + THE PROPOSALS README + `.context/tool-registry.md` + `.context/security-checklist.md` + `.context/testing.md` + `.context/rest-api.md` + `.context/settings-storage.md` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + `.github/copilot-instructions.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-spa-ui`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE VELOCITY DEPLOY GUIDE + `FOR_REVIEWERS.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 10, 2026 UPDATE (v1.2.2):** CHAT PROFILES READ-ONLY MODE, F&B ASSISTANT PACKS & GOOGLE OAUTH PRODUCTION READINESS. **CHAT PROFILES (PR #6977, PROPOSAL 015)** — `write` + `read-only` BUILT-INS RESOLVED SERVER-SIDE PER REQUEST (USER META → SITE DEFAULT → WRITE FAIL-SAFE — A CLIENT CAN NEVER WIDEN ITS OWN GRANT; CLIENT-SENT PROFILES HONOURED ONLY FOR `wp_mcp_ai_change_chat_profile` HOLDERS; GUESTS DEFAULT TO READ-ONLY); THE 11TH SECURITY CLASS `WP_MCP_AI_Read_Only_Profile_Gate` (PRIORITY 0, BEFORE THE DESTRUCTIVE-OPS GATE — DENY → ASK → ALLOW; 403 ENVELOPE + `chat_profile_blocked`/`chat_profile_escalation_attempt` AUDIT EVENTS); `GET/POST /mcp-ai/v1/chat-profile` DELIBERATELY NOT A TOOL (NO MID-RUN SELF-ELEVATION); `wp mcp-ai chat-profile` WP-CLI + PRO SPA V2 SELECTORS; PHASE D GAPS DOCUMENTED. **F&B ASSISTANT PACKS A1–A4 (PR #6982, PROPOSAL 062 PHASE 4)** — FOUR IMPORTABLE `nvoos-assistant` BUNDLES + `wp mcp-ai pro fnb seed-assistants` (READ + DRAFT TIERS, ACT OFF, `--include-image-tools` OPT-IN). **GOOGLE OAUTH PRODUCTION READINESS (PR #6981)** — `drive.file` SCOPE UNIFICATION BEHIND A FILTER (OFF THE CASA SURFACE), CALENDAR MINIMAL DEFAULT FOR NEW INSTALLS, UPSTREAM TOKEN REVOCATION ON DISCONNECT. **FIXED** — PRO SPA V2 DEFAULT-ASSISTANT DEAD REFERENCE + NON-ADMIN VISIBILITY (#6974), EMBEDDED SIDEBAR TOGGLE + LIVE SESSION STORAGE (#6976), WORKFLOW-BUILDER TS PARITY + FULL JS REBUILD (#6979), F&B ORACLE DRIFT (#6978), CG-AI EVOLVED-PROMPT ISOLATION (#6980). **BUILD** — SPA TAG-RELEASE FLOW (#6970) + DEMO-VIDEOS MANUAL-ONLY (#6972). **SUB-PROJECTS** — DOCS-HUB 0.5.2 → 0.5.3 (PCP 0 BLOCKING ERRORS; **LIVE ON THE wp.org DIRECTORY**) AND CONTENT-GRAPH 1.0.9 → 1.0.10 (EXCLUDED SOURCES NOW LEAVE THE GRAPH; RUN REBUILD GRAPH ONCE). **DOCS** — PROPOSAL 063 (PHRESHOS + CLOUDWAYS VELOCITY) ADDED; FIVE CODING-TIME SKILLS UPDATED IN PLACE (PLUGIN, WPORG-SUBMISSION, CHECKOUT-INTEGRATION, TEST-SUITE 68 → 69 PATTERNS, UPDATES). TOOL COUNT: ~353 BASE + ~1,339 PRO (~1,692 TOTAL; UNCHANGED). MODEL CATALOG: v2026.10.03 (UNCHANGED; 18 PROVIDERS). STALE BUILD ZIPS REMOVED: THE 1.1.99 OOS SET (30 FILES) + 4 SUPERSEDED ADDON ZIPS. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSALS 063 ×2 + THE PROPOSALS README + `.context/tool-registry.md` + `.context/security-checklist.md` + `.context/testing.md` + `.context/rest-api.md` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + `.github/copilot-instructions.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-wporg-submission`/`mcp-ai-wpoos-checkout-integration`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 8, 2026 UPDATE (v1.2.1):** FIRST RELEASE ON THE 1.2 LINE — THE F&B PRO TOOLKIT, DOCS HUB TOOLS & CHECKOUT, AND MCP SERVER IDENTITY. **FOOD & BEVERAGE MANAGEMENT PRO TOOLKIT (PR #6962, PROPOSAL 062)** — 21 `fnb_*` PRO TOOLS (METRICS M-01…M-21, MENU ENGINEERING, REPORTS R-01…R-13, DRAFTS) BEHIND THE `enable_fnb_toolkit` TOGGLE ON A DETERMINISTIC ENGINE VERIFIED AGAINST THE DEMO WORKBOOK'S CHECK TOTALS (20/20 ORACLE PASS — FOOD COST % 26.88%, BEVERAGE % 28.15%, TOTAL OPEX 9,988,745.79); 5 SCHEDULE + 2 WORKFLOW PRESETS; PHASES 4/5B/6/8/9/10 DEFERRED PER THE IMPLEMENTATION PLAN. **DOCS HUB CONTENT TOOLS (PR #6964)** — FIVE `docs_hub_*` PRO TOOLS (WRITE/READ/LIST/DELETE/REBUILD) WITH TRAVERSAL-SAFE PATH VALIDATION + GRACEFUL DEGRADATION WHEN THE PLUGIN IS INACTIVE. **MCP SERVER IDENTITY (PR #6956)** — THE `mcp_server_info` BASE TOOL (NON-SENSITIVE PAYLOAD), THE `list_mcp_tools` `_meta` BLOCK, AND THE `X-MCP-BRIDGE-NAME` SEAM (INFORMATIONAL ONLY). **DOCS HUB CHECKOUT UPSELL (PR #6963, ADDON 0.5.1 → 0.5.2)** — THE CONTENT GRAPH COMMERCE STACK PORTED INTO THE wp.org DOCS HUB PLUGIN (ADMIN-ONLY VENDOR REST, ALREADY-LICENSED SHORT-CIRCUIT, ON-DEMAND STRIPE MODAL, EXTERNAL SERVICES DISCLOSURE; FOLLOW-UP: TAG `docs-hub-v0.5.2` + SVN UPLOAD). **FIXED** — SKILL-CATALOGUE GAPS (#6954: SIDECAR INSTALLS, GITHUB TOKEN SUPPORT, VOLTAGENT DEFAULT REMOVED) AND THE ELEMENTOR PARTIAL-DEPLOY WARNING FLOOD (#6961). **SUB-PROJECT** — NVOOS-CONTENT-GRAPH 1.0.8 → 1.0.9 (#6959, PCP 0 ERRORS) + THE CHECKOUT-MODAL POLISH (#6958); PROPOSAL 061 (MCP REGISTRY PUBLISHING, DOCS-ONLY) PHASE 2 EXECUTED. **SKILLS** — THREE NEW CODING-TIME SKILLS (SPA-UI, TOOLKIT-CREATION, CHECKOUT-INTEGRATION — 63 → 66) + THE 1.0.9 LESSONS IN WPORG-SUBMISSION/TEST-SUITE (#6960). TOOL COUNT: ~353 BASE + ~1,339 PRO (~1,692 TOTAL; +1 BASE +26 PRO). MODEL CATALOG: v2026.10.03 (UNCHANGED; 18 PROVIDERS). STALE BUILD ZIPS REMOVED: THE 1.1.98 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSALS 062 ×3 + THE PROPOSALS README + `.context/tool-registry.md` + `.context/security-checklist.md` + `.context/testing.md` + `.context/rest-api.md` + `CLAUDE.md` + `MAINTAINER_MAP.md` + `.bmad/README.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `mcp-ai-wpoos-updates` SKILL + `ADDON_INVENTORY.md` + `docs/reference/tools/tool-reference.md` + THE OPEN-ITEMS TRACKER.

> **OCTOBER 6, 2026 UPDATE (v1.1.98):** FIGMA-TO-ELEMENTOR PIPELINE, UNIFIED BLUEPRINTS FIXES & THE DEPENDABOT SWEEP. **FIGMA-TO-ELEMENTOR DESIGN-TO-BUILD PIPELINE (PR #6934, PROPOSALS 057–059 — DOCS + SKILL, NO PHP)** — THE 7-STAGE AGENTIC PIPELINE (SCOPE → READ → PLAN → TOKENIZE → BUILD → VERIFY → HANDOFF) RIDES THE SHIPPED MCP APPS / OAUTH / A2A / PER-TOOLKIT MCP SERVER MACHINERY (FIGMA MCP READ SIDE, ELEMENTOR MCP WRITE SIDE; SINGLE-ASSISTANT + SPLIT TOPOLOGIES; NORMATIVE RULES — `get_design_context` FIRST, TOKENIZE-BEFORE-BUILD, DRAFTS ONLY, NEVER PUBLISH, FIGMA READ-ONLY; BUILD-MANIFEST CONTRACT + JSON SCHEMA); THE NEW BUNDLED SKILL `design-figma-to-elementor` SHIPS WITH IT (**CODING-TIME 62 → 63, BASE BUNDLED 75 → 76**) + THE USER GUIDE; PROPOSAL 058 (DTCG TOKEN IMPORT) IS THE FOLLOW-UP, 057 PARKED AS REFERENCE, PHASE 3 DEMO/VERIFY DEFERRED ON LIVE ENDPOINTS. **FIXED (PR #6933)** — THE UNIFIED BLUEPRINTS PAGE NO LONGER SHIPS EMPTY (ROOT-ANCHORED `examples` EXCLUSIONS — ALL 65 BLUEPRINT JSONS WERE BEING STRIPPED FROM RELEASE BUILDS) AND NOW GATES BLUEPRINTS ON TOOLKIT ENABLEMENT (BOTH AJAX HANDLERS REJECT DISABLED TOOLKITS, `post_title` CARD FALLBACK). **GATEWAY SYNC (PR #6927)** — `workflow_dispatch` TRIGGER + VERSION GUARD AGAINST STALE PROMOTIONS; `addons/mcp-gateway/CHANGELOG.md` TRACKS 0.1.0 → 0.1.1. **DEPENDABOT SWEEP (PR #6931)** — 138 OF 166 OPEN NPM ALERTS RESOLVED VIA BOUNDED IN-MAJOR BUMPS ACROSS 17 TREES (AXIOS, BRACE-EXPANSION@^1, SOURCE-MAP-JS, DOMPURIFY, PROXY-ADDR, COMPRESSION, JOI, KATEX, MOMENT, SIMPLE-GIT + ARGV-PARSER, BASIC-FTP, POSTCSS-SELECTOR-PARSER@^7, WEBPACK-DEV-MIDDLEWARE); 28 DEFERRED IN #6930; DASHBOARD DISMISSED (138 `fix_started` + 28 `tolerable_risk` → 0 OPEN). TOOL COUNT: ~352 BASE + ~1,313 PRO (~1,665 TOTAL; UNCHANGED). MODEL CATALOG: v2026.10.03 (UNCHANGED; 18 PROVIDERS). STALE BUILD ZIPS REMOVED: THE 1.1.96 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSALS 057–059 + THE PROPOSALS README + THE NEW `design-figma-to-elementor` SKILL ×2 + THE USER GUIDE + `.context/tool-registry.md` + `.context/security-checklist.md` + `.context/testing.md` + `.context/rest-api.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + THE `design-ai-assistant-admin` BUNDLED SYNC + `mcp-ai-wpoos-updates`/`mcp-ai-wpoos-dependabot-loop` SKILLS.
> **OCTOBER 6, 2026 UPDATE (v1.1.97):** ECC-INSPIRED HARNESS ENHANCEMENTS, OOS PARITY CLOSURE & GATEWAY PROTOCOL NEGOTIATION. **AGENT-HARNESS ENHANCEMENTS (PR #6912, PROPOSAL 056 — INERT BY DEFAULT)** — CASCADE MODEL ROUTING ON BOTH ENGINES (FRAMEWORK-CORE `CascadeRouter` + LEGACY `WP_MCP_AI_Cascade_Executor` GATE, ONE SWITCH + PRO JEV CLASSIFIER), THE `run_assistant_eval` + `scan_assistant_security` BASE TOOLS, HOOK PROFILES (MINIMAL/STANDARD/STRICT), THE SESSION DISTILLER'S CANONICAL `wp_mcp_ai_memory_stored` EVENT, AND THE PRO `suggest_workflows_from_history` TRACE-STORE MINER. **OOS PARITY GAPS CLOSED (PR #6913)** — THE DESTRUCTIVE-OPS GATE NO LONGER 500S ON THE OOS PATH (CANONICAL 428/429 ENVELOPES VIA `translate_gate_exception()`), THE OUTPUT GUARDRAIL + CITATION VERIFIER APPLY AT THE FINAL PAYLOAD ON ALL THREE SURFACES, AND `bin/check-chat-parity.php` (35 → 38 FEATURES) GAINS A `parity-check` CI JOB. **FIXED (PR #6914)** — THE MCP GATEWAY NEGOTIATES PROTOCOL VERSIONS (`negotiateProtocolVersion()`, `2024-11-05` FALLBACK), SO ZED AND OTHER STRICT MCP CLIENTS CONNECT. **NPM (PRS #6898/#6904–#6909/#6911)** — ALL 23 `packages/` LIVE ON THE PUBLIC REGISTRY (BRIDGE `latest` = 0.1.0-ALPHA.3; NVOOS-API/NVOOS-SSE-CLIENT 0.1.0-ALPHA.4 WITH VALID JS). TOOL COUNT: ~352 BASE + ~1,313 PRO (~1,665 TOTAL; +2 BASE +1 PRO). MODEL CATALOG: v2026.10.03 (UNCHANGED; 18 PROVIDERS). STALE BUILD ZIPS REMOVED: THE 1.1.95 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSALS 056 ×2 + THE PROPOSALS README + `.context/tool-registry.md` + `.context/oos-engine.md` + `.context/security-checklist.md` + `.context/testing.md` + `.context/rest-api.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + `mcp-ai-wpoos-test-suite`/`design-pro-workflow-builder`/`mcp-ai-wpoos-updates` SKILLS.
> **OCTOBER 5, 2026 UPDATE (v1.1.96):** NV oOS MCP BRIDGE NPX PACKAGE, MCP GATEWAY ADDON & PER-REQUEST MEMORY CUT. **NVOOS-MCP-BRIDGE (PR #6897, PROPOSALS 054/055)** — THE ZERO-DEPENDENCY `@nvdigitalsolutions/nvoos-mcp-bridge` NPM PACKAGE CONNECTS ZED / CLAUDE DESKTOP / CURSOR / CODEX TO ANY NV oOS SITE WITH ONE `npx` COMMAND (`nvoos-mcp` STDIO↔HTTP RELAY + `nvoos-mcp-ssh` FOR SSH-ONLY SITES; BYTE-IDENTITY CI SYNC FROM `bin/`); THE FLEET OPERATOR ADDON'S `generate_zed_json()`/`generate_claude_json()` EMIT COPY-PASTE `context_servers`/`mcpServers` BLOCKS ALONGSIDE THE HERMES YAML. **MCP GATEWAY ADDON (PR #6897, 0.1.0)** — A PUBLIC FLEET MCP ENDPOINT (STREAMABLE HTTP, MCP 2026-07-28) WITH PUBLIC API-KEY AUTH + ROTATION, PER-KEY RATE LIMITS, `<site-slug>.<tool>` NAMESPACING, AND FAIL-CLOSED ENV CONFIG. **PER-REQUEST MEMORY CUT + BOOTSTRAP HARDENING (PR #6896)** — PLAIN FRONT-END REQUESTS NO LONGER LOAD ~350 TOOL CLASSES (LAZY REGISTRY VIA `wp_mcp_ai_is_plugin_runtime_context()`, THIRD-PARTY-WINS SLUG CONFLICTS), THE OOS ENGINE PRE-WARM IS GATED OFF PAGE VIEWS, THE MODEL CATALOG IS READ ON `filemtime` CHANGE ONLY, PRO BLOB OPTIONS WRITE `autoload=false` WITH A ONE-TIME REPAIR, AND THE BOOTSTRAP-INTEGRITY GUARD + FAIL-SOFT LOADER MAKE PARTIAL UPDATES DEGRADE INSTEAD OF FATALING (A/B PROBE: 42 MB VS 74 MB PER FRONT-END RENDER). **FIXED (PR #6895)** — THE MEDIA WORKER'S RUNTIME VERSION STRINGS REPORT 3.4.0 AGAIN. TOOL COUNT: ~350 BASE + ~1,312 PRO (~1,662 TOTAL; UNCHANGED). MODEL CATALOG: v2026.10.03 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.94 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSALS 054/055 + THE TWO PLANS + `docs/operations/deployment/mcp-gateway-velocity-setup.md` (IN-WINDOW) + THE PROPOSALS README (IN-WINDOW) + `.context/media-worker.md` (IN-WINDOW) + `.context/tool-registry.md` + `.context/oos-engine.md` + `.context/settings-storage.md` + `.context/security-checklist.md` + `.context/testing.md` + `.context/rest-api.md` + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + `mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS.
> **OCTOBER 4, 2026 UPDATE (v1.1.95):** TOOLKIT HARDENING WAVE, REAL IMAGE PROCESSING, TOOLKIT LABELS & SSE KEEPALIVES. **REAL IMAGE PROCESSING (PR #6881, ISSUE #6877 — MEDIA WORKER 3.3.0 → 3.4.0)** — THE FOUR PLACEHOLDER IMAGE TOOLS NOW RUN REAL PROCESSING THROUGH THE WORKER SIDECAR (WAVE 1 SHARP-NATIVE `POST /api/image/enhance` + `/api/image/upscale` BEHIND THE NEW PRO `WP_MCP_AI_Sharp_Image_Processing` TRAIT; WAVE 2 `POST /api/image/edit` COLORIZE/STYLE_TRANSFER BEHIND THE NEW `WP_MCP_AI_Provider_Image_Edit` TRAIT) — SUCCESS META WRITTEN ONLY ON REAL SUCCESS. **NINE-TOOLKIT HARDENING WAVE (PRs #6875–#6893)** — CONFIRMED FATALS FIXED ACROSS DOCUMENT-GENERATION, IMAGE-PRODUCTION, CRM, ECA, ECOMMERCE, MEDIA (THE `year_month` TRAVERSAL CLOSED), HEALTHCARE, SHOPIFY-SYNC, ORCHESTRATION, AND THE LOOSE INCIDENT TOOLS + SHARED SERVICES (ALL MIRRORS BYTE-IDENTICAL TO CG PRO WHERE THEY EXIST); EMAIL-MARKETING VERIFIED CLEAN. **TOOLKIT LABELS (PR #6874)** — `list_mcp_tools` DERIVES TOOLKITS VIA THE NEW `get_tool_toolkit()` RESOLVER + `wp_mcp_ai_tool_toolkit` FILTER; THE NEWSLETTER 9.4.6+ BOOTSTRAP FATAL FIXED. **SSE KEEPALIVES (PR #6879)** — INTER-STEP COMMENT FRAMES KEEP LONG AGENTIC CHAT STREAMS ALIVE THROUGH PROXIES. **NEW SKILL `mcp-ai-wpoos-toolkit-audit`** (62 SKILLS, #6875). TOOL COUNT: ~350 BASE + ~1,312 PRO (~1,662 TOTAL; UNCHANGED). MODEL CATALOG: v2026.10.03 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.93 OOS SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/project/plans/image-production-sidecar-cluster-plan.md` (IN-WINDOW) + `docs/project/proposals/sse-stream-hardening-long-run-offload-proposal.md` (IN-WINDOW) + `.context/media-worker.md` (IN-WINDOW) + THE PROPOSALS README + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + `mcp-ai-wpoos-toolkit-audit` (IN-WINDOW) + `mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS.
> **OCTOBER 3, 2026 UPDATE (v1.1.93):** FLEET STATUS MONITORING, WP-CLI PARITY, FLOWHUB MCP APPS & THE OCTOBER MODEL CATALOG. **MEDIA WORKER FLEET STATUS MONITORING (PR #6849, WORKER 3.2.0 → 3.3.0)** — AN OPT-IN (`STATUS_ENABLED=1`) STATUS MODULE (HEARTBEAT VALIDATION, `at_risk` → `major_outage` STATE MACHINE, DEAD MAN'S SWITCH SWEEPER, SYNTHETIC CHECKS THROUGH THE SSRF GUARD, HMAC-SIGNED ALERTS, OPENMETRICS, PUBLIC STATUS PAGE) PLUS THE PLUGIN HALF: HEARTBEAT EMITTER, ALERT POLLER, `remote_monitor` SOURCE, **2 NEW BASE TOOLS** (`get_fleet_status`, `get_site_uptime`), `GET /mcp-ai/v1/status/sites`, AND THE PRO STATUS DASHBOARD FLEET SECTION. **WP-CLI PARITY & HARDENING (PR #6852, PROPOSAL 050)** — `includes/cli/` DISPATCHER EXTRACTION, `manage_options` GATING, `wp mcp-ai tool call`, NEW `security`/`model` BASE COMMANDS + NINE PRO COMMAND TREES (`crm`, `incident`, `maintenance`, `schedule`, `workflow`, `vault`, `remote-site`, `communication`, `media-studio`), CANONICAL `mcp-ai` NAMESPACES WITH LEGACY ALIASES. **FLOWHUB MCP APPS (PRs #6854/#6861)** — FLOWHUB MCP CONNECTIONS JOIN THE ASSISTANT MCP APPS DROPDOWN WITH OAUTH LOGIN, AND THE CONNECTION PROXY NOW CARRIES INTO EVERY MCP APPS GATEWAY REQUEST. **FINANCIAL PLANNER OPENSTOCK PARITY (PR #6857, PROPOSAL 051)** — FINNHUB BYO-KEY PROVIDER AT THE YFINANCE FILTER SEAM; **+3 PRO TOOLS** (`watchlist_sync`, `market_overview_widget`, THE ORPHANED `import_financial_planning_blueprint` REGISTERED); PRICE-ALERT DATA-MODE PARITY; ANALYST BLUEPRINT. **OCTOBER MODEL CATALOG (PR #6863)** — CATALOG v2026.10.03, 238 MODELS, **18 PROVIDERS — Z.AI JOINS**, NEW GPT-6/CLAUDE-5.5/GEMINI-3.8 MODELS, REFRESHED DEFAULTS. **FIXED (PRs #6853/#6855/#6856/#6858/#6859)** — MEDIA STUDIO `/ai/generate` 500 (VALIDATION FAILURES NOW HTTP 400; MEDIA STUDIO 0.6.1), SCHEDULES NO LONGER TRIGGER ON CREATE/SAVE, `aspect_ratio: 'auto'` PASSES THE VALIDATED GEMINI TOOLS. **ADVISORY (PR #6850)** — UNDICI 7.30.0 ACROSS 8 ADDON LOCKFILES. TOOL COUNT: ~349 BASE + ~1,312 PRO (~1,661 TOTAL; +2 BASE +3 PRO). MODEL CATALOG: v2026.10.03. STALE BUILD ZIPS REMOVED: THE 1.1.91 OOS SET (6 FILES) + SUPERSEDED MEDIA-STUDIO/SAAS-CONTROLLER ADDON ZIPS (5 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/operations/wp-cli.md` (IN-WINDOW) + PROPOSALS 050/051 + PROPOSALS README + `docs/features/remote-sites.md` (IN-WINDOW) + `docs/project/plans/media-worker-status-monitoring-plan.md` (IN-WINDOW) + `addons/media-studio/README.md` + THE TWO MODEL DOCS (IN-WINDOW) + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + `design-elementor-mcp-connection`/`design-pro-schedule-manager`/`design-analytics-reporting`/`design-media-workflow`/`design-product-research`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS.
> **OCTOBER 2, 2026 UPDATE (v1.1.92):** MEDIA STUDIO AI FASHION PRODUCTION, INLINE VISION DATA URLS & PROVIDER-CONTENT FIXES. **MEDIA STUDIO FASHION PRODUCTION SUITE (PRs #6839/#6844, ADDON 0.1.0 → 0.6.0)** — A `fashion-studio` AI MODE WITH EIGHT GEMINI-DRIVEN TRANSFORMS (ON-MODEL, MODEL-SWAP, FACE-SWAP, BACKGROUND, RECOLOR, PACKSHOT, DETAIL-REPAIR, TRY-ON) BEHIND THE D-1 CONSENT GATE + D-3 COST TRIPWIRES + FORCED DISCLOSURE WATERMARKS; PRO FASHION IDENTITIES + BATCH/REVIEW QUEUE (`mcp_ai_fashion_model`/`mcp_ai_fashion_job` CPTs); MARKETPLACE OUTPUT PIPELINE; IPTC 2025.1 XMP + BEST-EFFORT C2PA PROVENANCE; A FASHION VIDEO TRANSFORM; **8 NEW PRO TOOLS** (`fashion_onmodel_generate` … `fashion_identity_manage`, SELF-GATED ON THE MEDIA STUDIO AI SERVICE); THE WORKFLOW BUILDER `fashion` PRESET CATEGORY. **INLINE VISION DATA URLS + PAYLOAD OPTIMIZATION (PR #6846)** — OPENAI/DEEPSEEK VISION REQUESTS NOW CARRY SERVER-FETCHED BASE64 BYTES (NO MORE PROVIDER-SIDE DOWNLOAD FAILURES ON HOTLINK-PROTECTED/CDN/STAGING MEDIA); 2048PX VISION-TILE CAP + OPAQUE-PNG→JPEG RE-ENCODE; NEW CHAT CLIENT → FEATURES → INLINE IMAGE OPTIMIZATION TOGGLE (DEFAULT ON). **PROVIDER CONTENT + CREDENTIAL FIXES (PR #6845)** — RESEARCH TOOLS NO LONGER FATAL ON ARRAY AI CONTENT (SHARED NORMALIZATION TRAIT); DEEPSEEK FLATTENS ARRAY CONTENT BLOCKS; `create_post` TAG MATCHING ON WORD BOUNDARIES; VISION TOOLS RESOLVE KEYS VIA THE CREDENTIAL RESOLVER. **COVERAGE MANIFEST REGENERATED (PR #6847)**. TOOL COUNT: ~347 BASE + ~1,309 PRO (~1,656 TOTAL; +8 PRO). MODEL CATALOG: v2026.09.22 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.90 SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/project/plans/media-studio-fashion-photography-*.md` (IN-WINDOW) + `addons/media-studio/README.md` + `addons/pro/includes/fashion/README.md` + `addons/pro/includes/tools/fashion/README.md` + `addons/pro/includes/tools/research/README.md` (IN-WINDOW) + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + `design-pro-workflow-builder`/`design-product-photography`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-updates` SKILLS.

> **OCTOBER 1, 2026 UPDATE (v1.1.91):** FLOWHUB MCP MODE, MCP APP OAUTH DISCOVERY & JSON ENVELOPE PROTECTION. **FLOWHUB CONNECTION MCP MODE (PR #6836)** — A `flowhub_mode` SELECTOR ON FLOWHUB REMOTE SITES CONNECTIONS (MCP MODE = BACKEND FOR THE FLOWHUB TOOLKIT MCP SERVER) WITH PROXY INHERITANCE: MCP-TRIGGERED REFRESH/SYNC CALLS ROUTE THROUGH THE EXPLICIT-CONNECTION PATH (DECRYPTED CREDENTIALS + THE CONNECTION'S ENCRYPTED PROXY VIA `http_api_curl`); EXPLICIT `connection_id` ALWAYS WINS; GENERIC SEAM VIA `WP_MCP_AI_Toolkit_Server_Base::get_mcp_connection_id()`. **MCP APP OAUTH DISCOVERY PER MCP SPEC (PR #6835)** — THE FULL DISCOVERY CHAIN (RFC 8414 + §3.2 PATH INSERTION, RFC 9728 PROTECTED-RESOURCE METADATA TRYING EVERY `authorization_servers` ENTRY, 401 `WWW-Authenticate` PROBE, OIDC + WORDPRESS REST FALLBACKS) WITH BOTH-ENDPOINTS VALIDATION AND PER-ATTEMPT DIAGNOSTICS SURFACING REAL TRANSPORT ERRORS. **OAUTH REDIRECT ALLOWLISTS (PRs #6831/#6832)** — LINKEDIN, QUICKBOOKS, MAILJET, AND YAHOO CONNECT BUTTONS NO LONGER BOUNCE TO WP-ADMIN. **JSON ENVELOPE PROTECTION (PR #6827)** — ORCHESTRATION CCTS GATE ON THE PHYSICAL TABLE (`is_storage_ready()`: TABLE + EVERY REQUIRED COLUMN) AND THE NEW `WP_MCP_AI_Db_Output_Guard` WRAPS CENTRAL TOOL DISPATCH — NO SURFACE LEAKS DB ERROR HTML INTO A JSON RESPONSE. **FIXED (PRs #6829/#6830)** — SECURITY EVENTS TABLE + CSV EXPORTER READ CANONICAL `event_type`/`ip_address` KEYS; THE ORCHESTRATION DASHBOARD NO LONGER RENDERS TWICE. **DEPENDENCY ADVISORIES (PRs #6833/#6834)** — NODEMAILER ≥10.0.9 (PRO + MEDIA-WORKER, GHSA-g57g-f23g-4646) AND THE fast-uri ≥4.1.5 OVERRIDE FLOOR (GHSA-jvvf-x445-j334, 4 TREES EACH). **ECOSYSTEM PORT (PR #6825)** — THE RF-DETR CLUSTER PORTS BYTE-IDENTICAL INTO `nvoos-content-graph-pro` (WAVE F3 SUB-CLUSTER 1, TRACKER ROW APPENDED). TOOL COUNT: ~347 BASE + ~1,301 PRO (~1,648 TOTAL; UNCHANGED). MODEL CATALOG: v2026.09.22 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.89 SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/features/remote-sites.md` + `docs/toolkits/flowhub-integration.md` (IN-WINDOW) + THE THREE `mcp-ai-wpoos-plugin` SKILL COPIES + RELEASE-NOTES + `mcp-ai-wpoos-dependabot-loop`/`mcp-ai-wpoos-test-suite`/`mcp-ai-wpoos-ecosystem-port`/`mcp-ai-wpoos-updates` SKILLS.

> **SEPTEMBER 30, 2026 UPDATE (v1.1.90):** RF-DETR VISION COGNITION, STRICT MCP SCOPE & MEMORY IDENTITY CLOSURE. **RF-DETR COGNITION ENHANCEMENT (PROPOSAL 049, PR #6824)** — SELF-HOSTABLE APACHE-2.0 SOTA DETECTOR BEHIND ONE PRO HTTP CLIENT (`WP_MCP_AI_ROBOFLOW_INFERENCE_SERVICE`, THREE TRUST TIERS: KEY-LESS SELF-HOST LOOPBACK/PRIVATE, DEDICATED, SERVERLESS CLOUD API — FAIL-CLOSED CREDENTIALS, SSRF-GUARDED URLS); **TWO NEW PRO TOOLS** (`rfdetr_detect` BOXES/MASKS/KEYPOINTS, `rfdetr_catalog_search` FINE-TUNED CATALOG MODELS); THE `roboflow` PROVIDER JOINS `analyze_image_objects` (NO NEW SLUG); `identify_image` RUNG 3c REPORTS `rfdetr_detections` (CLASS-GUARDED); XL/2XL BEHIND A PML CONSENT TOGGLE. **UPWORK MCP AS FIRST-CLASS MCP APPS REFERENCES (PR #6823)** — THE "ADD FROM REMOTE SITES" DROPDOWN + CHAT-TIME REF RESOLUTION + POST-LOGIN PERSISTENCE. **STRICT MCP ASSISTANT-SCOPE TOGGLE (PR #6819)** — OPT-IN `mcp_require_assistant_scope` FAILS `tools/list`/`tools/call` CLOSED WITH HTTP 403. **MEMORY IDENTITY + IDOR CLOSURE (PR #6815)** — CONTEXT-RESOLVED `agent_id`, `manage_options`-GATED CROSS-AGENT ACCESS (403), CREDENTIAL-PATTERN SCAN, EXPIRY SIGNALLING. **LETTERHEAD PERSONALIZATION (PR #6816)** — `Dear {{to_name}}` + CONDITIONAL BLOCKS + DIRECT-FILESYSTEM TEMPLATE READS. **DEPENDENCY ADVISORIES (PR #6817)** — JS-YAML ≥5.4.1 + WEBPACK-DEV-MIDDLEWARE ≥8.3.0 ACROSS 13 TREES (15/17 ALERTS). TOOL COUNT: ~347 BASE + ~1,301 PRO (~1,648 TOTAL; +2 PRO). MODEL CATALOG: v2026.09.22 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.88 SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + PROPOSAL 049 + PLAN + `docs/project/proposals/README.md` (IN-WINDOW) + `docs/operations/deployment/roboflow-inference-server-setup.md` (IN-WINDOW) + `docs/features/memory/AGENT-MEMORY-COMPLETE-GUIDE.md` + `docs/security/SECURITY_AUTHENTICATION_COORDINATION.md` + `docs/reference/tools/tool-reference.md` (IN-WINDOW) + `.agents/skills/mcp-ai-wpoos-plugin/` (SLIMMED + RELEASE-NOTES.md) + NEW `mcp-ai-wpoos-dependabot-loop` SKILL.

> **SEPTEMBER 29, 2026 UPDATE (v1.1.89):** GOOGLE CLASSROOM ECA, DESIGN SYSTEM RENAME + EMAIL TEMPLATES & UPWORK MCP MODE. **GOOGLE CLASSROOM INTEGRATION FOR THE ECA TOOLKIT (PROPOSAL 046, PR #6809)** — SHARED `includes/google/` CLASSROOM FOUNDATION MIRRORING THE CALENDAR STACK (RESTRICTED-SCOPE DISCIPLINE, `RESOURCE_EXHAUSTED` BACKOFF, TERMINAL `@MissingGrant`, PUB/SUB PUSH WITH SHARED-SECRET VERIFICATION + WEEKLY RENEWAL), A `google_classroom` REMOTE SITES CONNECTION TYPE WITH A REAL `courses.list` TEST PROBE, **12 NEW ECA TOOLS** (COURSES, ROSTERS, ANNOUNCEMENTS, COURSEWORK, SUBMISSIONS, GUARDIANS, ANALYTICS, PUSH WATCH) WITH A NIGHTLY JITTERED SYNC ENGINE — ALL BEHIND `enable_eca_classroom_integration` (DEFAULT OFF); NEW BASE REST ROUTE `mcp-ai/v1/google-classroom/webhook`. **DESIGN SYSTEM ADDON RENAME + TOKEN-DRIVEN EMAIL TEMPLATES (PR #6810, PROPOSALS 047/048)** — `addons/crocoblock-ds/` → `addons/nvoos-design-system/` (**0.1.0 → 0.3.0**, ZERO-BREAKAGE SHIMS), 5 BUILT-IN ACCESSIBLE TEMPLATES, GLOBAL `wp_mail` WRAPPER, WCAG/EMC AUDIT GATES, MULTIPART `AltBody`, OPT-IN WOOCOMMERCE REBRAND, PAPER STORE BRIDGE, **8 ADMIN-GATED `nds_*` TOOLS** (ADDON-PROVIDED, NOT COUNTED), AND TWO LATENT ADDON BUGS FIXED. **UPWORK MCP MODE (PR #6804)** — THIRD `upwork_mode` AGAINST THE OFFICIAL UPWORK MCP GATEWAY (51 `upwork__*` TOOLS) VIA A SESSIONFUL BRIDGE, `org_uid` RESOLUTION, ENCRYPTED-TOKEN OAUTH (`connection_ref`). **FIXED (PR #6805)** — VISION ATTACHMENTS VIA THE `input_image` SEGMENT PATH WITH NATIVE DEEPSEEK VISION, CANONICAL REMOTE-CONNECTION SLUG MAPPING + ACTIONABLE 404S, EZuite `item_code` ENFORCEMENT, PER-PROVIDER MODEL-SETTING MIGRATION; **HANDSHAKE CACHE (PR #6802)** — UPWORK TEST CONNECTION ~24.9S → ~8.5S. **SECURITY (PRs #6807/#6806)** — 0 OPEN CODEQL ALERTS + IP-ADDRESS/UNDICI/MULTER PATCHES. TOOL COUNT: ~347 BASE + ~1,299 PRO (~1,646 TOTAL; +12 PRO). MODEL CATALOG: v2026.09.22 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.87 SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/features/remote-sites.md` + PROPOSALS 046/047/048 (IN-WINDOW) + `docs/project/proposals/README.md` + `docs/reference/tools/tool-reference.md` + `docs/reference/tools/tool-status.txt` + `docs/project/ADDON_INVENTORY.md` + `includes/google/README.md` + `addons/nvoos-design-system/README.md` + `addons/pro/includes/eca/README.md` + `addons/pro/includes/mcp-apps/README.md` + `addons/pro/README.md` + `docs/operations/troubleshooting/orchestration-dashboard-diagnostic.html`.

> **SEPTEMBER 27, 2026 UPDATE (v1.1.87):** PARITY SUITE, IMAGE IDENTIFICATION & OUTBOUND BOOKING. **MCP-WORDPRESS PARITY SUITE (PR #6777)** — 30 NEW NATIVE BASE TOOLS PORTED FROM THE MIT UPSTREAM: COMMENT CRUD (`list_comments`–`delete_comment`), USER CRUD (`list_users`–`delete_user`), CONTENT/MEDIA/TERMS (`get_post_revisions`, `get_term`, `delete_term`, `get_media`, `upload_media`, `update_media`, `delete_media`), SITE SETTINGS + APPLICATION PASSWORDS (`get/update_site_settings` ALLOWLIST-ONLY, `list/create/delete_application_passwords` LOG-MASKED), AND A 9-TOOL SEO TOOLKIT — WITH CAPABILITY CHECKS, MULTISITE GUARDS, AND NEW `comment_id`/`user_id`/`attachment_id` ID-HANDOFF CONTRACTS. **NON-LLM IMAGE IDENTIFICATION LADDER (PROPOSAL 043, PRS #6780/#6785)** — `identify_image` ORCHESTRATES METADATA → PERCEPTUAL-HASH MEDIA LOOKUP → CLASSIC CLOUD VISION DETECTION → LAYOUT DESCRIPTION → OPTIONAL REVERSE-IMAGE SEARCH WITHOUT A VISION LLM; 5 BASE TOOLS JOIN THE MEDIA GENERATION PRESET + 2 PRO TOOLS (`ocr_image_classic`, `search_similar_images`); EVERY EXTERNAL RUNG IS KEY-GATED AND FAILS CLOSED. **OUTBOUND APPOINTMENT BOOKING TOOLKIT (PROPOSAL 044, PR #6786)** — GATED PRO TOOLKIT (`enable_outbound_booking_toolkit`) WITH ICP LISTS, HOURLY SEQUENCE ENGINE, DM APPROVAL BOARDS, ANGLE-BANK A/B TESTS, BOOKING LINKS + SHORTCODE + RATE-LIMITED HONEYPOTTED PUBLIC BOOKING ENDPOINT, AND 3 NEW PRO TOOLS. **MCP-WORDPRESS GATEWAY ADDON (PR #6778)** — AUTH-GATED STREAMABLE HTTP MCP SERVER FOR CLOUDWAYS VELOCITY (`addons/mcp-wordpress-gateway/`, SUBTREE-SPLIT DEPLOY TO THE `nvoos-mcp-wordpress` MIRROR). **SESSION-BUDGET WARNINGS (PR #6776)** — BLOCKED-SESSION MESSAGES POINT AT THE REAL RESET PATH; THE DORMANT 75% HOOK INJECTS A ONE-SHOT WARNING VIA THE NEW `wp_mcp_ai_chat_messages` FILTER; THE TWO UNTRACKED ELEMENTOR BUNDLED SKILLS ARE COMMITTED. **RESTRICTION NOTICE FIXED (PR #6779)** — DISTINCT-USER COUNTING + RENDER-TIME SWEEP + LIFT PRUNING. **UPWORK REFINEMENTS (PR #6784)** — IN-PLACE `workflow_steps` EDITING + `exclude_keywords`/TIER/BUDGET PARSING, BYTE-IDENTICAL CG PRO PORT. TOOL COUNT: ~347 BASE + ~1,287 PRO (~1,634 TOTAL; +35 BASE +5 PRO). ADDONS: 27 → 28. MODEL CATALOG: v2026.09.22 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.85 SET (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/developer/mcp-wordpress-tool-parity.md` + `docs/features/performance/*` + `docs/operations/deployment/mcp-wordpress-velocity-setup.md` + `docs/reference/tools/tool-reference.md` + PROPOSALS 043/044 (IN-WINDOW) + `docs/features/agent-skills.md` + `docs/project/ADDON_INVENTORY.md`.

> **SEPTEMBER 25, 2026 UPDATE (v1.1.86):** MCP SERVER CONNECTIONS, HIGGSFIELD MEDIA PROVIDER, LOG FILTERS & DELIVERY TEMPLATES. **MCP APPS AS A REMOTE SITES CONNECTION TYPE (PR #6761, PROPOSAL 041)** — NEW `mcp_server` CONNECTION TYPE WITH AES-256-CBC-ENCRYPTED CENTRAL CREDENTIALS, A REAL JSON-RPC HANDSHAKE TEST CONNECTION, TOOL DISCOVERY WITH PERSISTED SNAPSHOTS, RESTRICTED-HOST ENFORCEMENT, AND AUTH MAPPING ONTO MCP (ELEMENTOR APPLICATION PASSWORDS → `basic`); PER-ASSISTANT `connection_ref` REFERENCE MODE RESOLVES CREDENTIALS DECRYPT-ON-USE AT CHAT TIME (NEVER WRITTEN BACK TO POST META) WITH AUTO-DISABLE ON MISSING IMPORT REFS; ASSISTANT EXPORT/IMPORT REDACTS MCP APP `token`/`oauth_data` BY DEFAULT (OPT-OUT FILTERS). **FOUR NEW HIGGSFIELD BASE TOOLS (PR #6772, PROPOSAL 042)** — `generate_higgsfield_video` (FIVE VERIFIED MODELS BEHIND ONE `model` PARAM), `generate_higgsfield_image` (SOUL V2/SOUL CINEMA), `check_higgsfield_request`, `cancel_higgsfield_request` ON THE SHARED `WP_MCP_AI_Higgsfield_Client` (TWO-PART `KEY ID:SECRET` AUTH, SUBMIT/STATUS/CANCEL LIFECYCLE, BACKOFF+JITTER POLLING, IMMEDIATE DOWNLOAD); ALSO FIXES THE TYPESAFE TOOL SCHEMAS + PRO COVERAGE MANIFEST. **`get_system_logs` FILTERS (PR #6768)** — OPTIONAL AND-COMBINED `since`/`levels`/`search` FILTERS OVER THE STRUCTURED BUFFERS + FILE LOGS WITH A FILTERS SUMMARY (RESOLVED UTC CUTOFF) AND PER-FILE `filtered_out` COUNTS; `parse_since()` IS THE SHARED CANONICAL PARSER; CG AI PORTS BASE-IDENTICAL. **ACTION-ITEMS TEMPLATE + SMART EXCERPTS (PR #6773)** — SCHEDULED DIGESTS SEND ONLY THE ACTIONABLE SECTION (`action_items`, EMAIL + CHAT) AND PREFER THE RESPONSE'S OWN SUMMARY/TL;DR/ACTION SECTIONS OVER BLIND 80-WORD TRIMS. **TOOL COSTS IN FINAL LABELS (PR #6771)** — TOP-LEVEL `toolResult.cost` ENVELOPE ON THE AGENTIC LOOP + SSE STREAMING WITH TOOL-BUBBLE BADGES. **ENVIRONMENT STATUS FIXED (PR #6767)** — ALWAYS-ON "NO ASSISTANTS PUBLISHED" WARNING + DEAD DEFAULT-ASSISTANT BRANCH REPAIRED; NEW `plugin.default_provider_model` RESOLVES THE EFFECTIVE PER-PROVIDER MODEL. TOOL COUNT: ~312 BASE + ~1,282 PRO (~1,594 TOTAL; +4 BASE — THE HIGGSFIELD QUARTET). MODEL CATALOG: v2026.09.22 (UNCHANGED). STALE BUILD ZIPS REMOVED: THE 1.1.84 WP.ORG PACKAGE SET (6 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/features/assistant-import-export.md` + `docs/features/remote-sites.md` + `docs/tool-status.txt` (IN-WINDOW, #6761/#6772) + `docs/project/proposals/041-*.md` + `042-higgsfield-video-provider-integration.md` (IN-WINDOW).

> **SEPTEMBER 22, 2026 UPDATE (v1.1.84):** TYPESAFE JEV ENHANCEMENT WAVE. **API FIDELITY (PHASE 0, PR #6747)** — NOUL CRITERIA + STRUCTURED ENTRYTYPE FIELDS (RECURSIVE TWO-GATE SANITISATION WALK); BOUNDED 429/5XX RETRIES HONOURING `retry-after` ON THE NATIVE CLIENT + OPENROUTER DECISIONS BRIDGE (4XX/TRANSPORT NEVER RETRIED; THE BRIDGE DEFAULTS TO `typesafe/jev-1.13`); AN OPT-IN ADVISORY DECISION CACHE (`enable_typesafe_cache`, ZEROED USAGE ON HITS, ENDPOINT/BASE/MODEL/PAYLOAD KEYING); A `typesafe_endpoint` OVERRIDE; THE `jev-preview` ALIAS; `min_confidence`/`weights`/ADVISORY TOKEN WARNINGS + USAGE ALIASES ON `typesafe_decide`. **NEW BASE TOOL `typesafe_guardrail` (PHASE 1, PR #6747)** — ONE NOUL QUESTION PER HAZARD CATEGORY → ADVISORY PASS/REVIEW/BLOCK VERDICTS; NEW BUNDLED SKILL `mcp-ai-wpoos-jev-decisions` (BUNDLED SKILLS 74 → 75). **PRO JEV INTEGRATIONS (PHASE 2, PR #6747)** — OPT-IN FAIL-OPEN GUEST-CHAT GUARDRAIL (`enable_jev_guest_guardrail` ON THE LAYER I PRE-CHAT FILTER), ADVISORY CITATION CHECKING ON `generate_research_report`/`research_eca`, AND THREE NEW `manage_options`-GATED TOOLS `typesafe_rerank`/`typesafe_eval`/`typesafe_skill_select`. **CAPABILITY FIX (PR #6745)** — `typesafe_decide`'S DECLARED CAPABILITY MATCHES ITS ENFORCED ADMIN GATE (METADATA-ONLY, CI-PINNED). **PROPOSAL + PLAN 040** (PR #6746) — EXTRACTION TOOLS, THE CG PORT CLUSTER, AND NV CLOUD PASSTHROUGH REMAIN DEFERRED. TOOL COUNT: ~308 BASE + ~1,282 PRO (~1,590 TOTAL; +1 BASE +3 PRO). MODEL CATALOG: v2026.09.22 (+`jev-preview`). STALE BUILD ZIPS: NONE REMOVED THIS PASS (THE 1.1.83 SET IS RETAINED AS THE CURRENT RELEASE ARTIFACTS). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/features/ai-providers/typesafe.md` + `docs/reference/tools/tool-reference.md` (IN-WINDOW, #6745/#6747) + `docs/project/proposals/040-typesafe-jev-enhancements*.md` (IN-WINDOW, #6746).

> **SEPTEMBER 21, 2026 UPDATE (v1.1.83):** TOOL GUIDANCE, JEV DECISIONS, PRO BOOTSTRAP HARDENING & UPWORK-WORKFLOW RELEASE. **TOOL DESCRIPTION ENGINEERING** (PRs #6686, #6695, #6687–#6723) — EVERY BASE+PRO TOOL CLASS (~1,487 TOOLS ACROSS 1,584 FILES) NOW CARRIES MODEL-FACING USAGE GUIDANCE: A NEW `WP_MCP_AI_Tool_Usage_Guidance_Interface` (WHEN_TO_USE / WHEN_NOT_TO_USE / RELATED_TOOLS / NOTES) ASSEMBLES A COMPACT `[Usage: …]` SUFFIX ON THE MODEL-FACING PAYLOAD, LEGACY-FORMAT CLASSES OPT IN THROUGH `WP_MCP_AI_Legacy_Tool_Wrapper`, AND THE `WPMCPAI.Tools.ToolDescriptionGuidance` SNIFF IS ENFORCED AT SEVERITY 5 (FULL-TREE GATE 1,584/1,584 FILES, 0 WARNINGS — EVERY NEW TOOL CLASS WITHOUT GUIDANCE SURFACES ON PRs). **TYPESAFE JEV DECISION PROVIDER** (PR #6728) — A FIRST-CLASS *DECISION* PROVIDER DELIBERATELY SEPARATE FROM CHAT: TYPED CHOICE/SCORE/NOUL DECISIONS (70–500 MS) VIA A NEW DECISION-CLIENT CONTRACT + OPENROUTER DECISIONS BRIDGE + THE NEW BASE TOOL `typesafe_decide` (CANONICAL ENVELOPE, ADVERSARIAL-STATE CAVEAT); PRO CASCADE ROUTING (`jev_routing`) + OPT-IN RESEARCH SOURCE FILTER. **"THE ASSISTANT BUILDER" META-ASSISTANT** (PR #6727) — SEEDED ON ACTIVATION; DESIGNS/BUILDS/VERIFIES OTHER ASSISTANTS (ROSTER 6 → 7). **ID-HANDOFF DATA CONTRACTS** (PRs #6729–#6739) — EVERY ID-BEARING TOOL FAMILY (POST, CRON, TERM, ASSISTANT, VECTOR STORE, BATCH, PRO SCHEDULE, TOOLKIT_CPT, MEDICAL RECORD, PLAN, CALENDAR, WPCODE, SESSION, MEMBER, WEBCHAT ROOM) DECLARES PRODUCES/CONSUMES HANDOFFS WITH PERMANENT MANIFEST-DRIVEN HONESTY + ROUND-TRIP SUITES. **OPT-IN ADAPTIVE TOOL CAP** (`wp_mcp_ai_adaptive_tool_cap` + PER-ASSISTANT THREE-STATE OVERRIDE) + **LAZY SCHEMA LOADING** (`tool_slug`/`include_schemas` ON `list_mcp_tools`, PR #6686). **PRO BOOTSTRAP INCOMPLETE-INSTALL GUARD** (PR #6677) — PARTIAL PRO DEPLOYS DEGRADE TO AN ADMIN NOTICE INSTEAD OF A SITE-WIDE FATAL. **TELEGRAM AUTO-CHUNKING** (PR #6677) — `send_telegram_message` SPLITS >4,096-CHAR MESSAGES AT PARAGRAPH → LINE → HARD BOUNDARIES. **UPWORK PIPELINE** (PRs #6678–#6680, #6682, #6684) — WEB_SEARCH-MODE + API CREDENTIAL GATING, CATEGORY-PAGE DROPPING + SERP BUDGET/TYPE/RECENCY EXTRACTION, ALWAYS-ON BROAD SECOND PASS, `sort`/`location` ARGS, AND WORKFLOW DELIVERIES SHIP THE **FULL 50-ITEM RESULT SET** WITH PER-ITEM URLS RENDERED AS ONE PROPERLY NUMBERED LIST; STEPS RENDER AS A COMPACT EXECUTION LOG (PR #6679). **GMAIL `connection_id: "settings"` + SKILL/OKF SELF-CORRECTION** (PR #6677). **USAGE MONITOR SAVES AGAIN** (PR #6726) — THE DASHBOARD SAVE HANDLER NOW APPLIES THE MONITOR BRIDGE FILTER. **WEBCHAT FIXES** (PRs #6738/#6740) — `log_activity()` LATENT FATAL → `log_event`; SQL PREPARE WARNINGS FIXED AT THE ROOT. **PLAYGROUND OLLAMA DEMO** (PR #6683) — PERMALINK SEED FIX ENDS THE FRESH-INSTALL LANDING 404; LOCAL `npx` IS THE PRIMARY TEST PATH. **NPM ADVISORIES CLOSED** (PR #6681 — ADM-ZIP 0.6.1, JS-YAML 4.3.2, COLORD 2.10.0). **CANONICAL ENVELOPE MIGRATIONS** — FIVE REGULATORY TOOLS (PR #6689) + `format_code_prettier` (PR #6737). TOOL COUNT: ~307 BASE + ~1,279 PRO (~1,586 TOTAL; +1 BASE — `typesafe_decide`, PR #6728). STALE 1.1.81 BUILD ZIPS REMOVED (30 FILES), THEN THE 1.1.82 SET (30 FILES) AFTER THE 1.1.83 WP.ORG PACKAGES REBUILT. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + `docs/features/tool-description-guidelines.md` (IN-WINDOW, #6686) + `docs/project/proposals/P3-data-contract-rollout-plan-2026-09.md` (IN-WINDOW, #6739).

> **SEPTEMBER 18, 2026 UPDATE (v1.1.82):** PLAYGROUND DEMOS, PRO SPA & HARDENING RELEASE. **TWO ONE-CLICK WORDPRESS PLAYGROUND DEMO BLUEPRINTS** — CONTENT GRAPH "PROJECT ASTERIA" (PR #6662; SEEDED SCI-FI UNIVERSE: 26 POSTS / 5 PAGES / 3 TRUE ORPHANS; DETERMINISTIC BUILD VIA THE PUBLIC `nvoos_content_graph/initial_build` HOOK; 49 NODES / 255 EDGES / 5 COMMUNITIES) AND **NV OOS COMPLETE × LOCAL OLLAMA** (PR #6663; PLAYGROUND RUNS WORDPRESS IN THE BROWSER SO THE PLUGIN'S `localhost:11434` ENDPOINT IS THE USER'S MACHINE — PROVIDER PRE-WIRED, OMA ASSISTANT, TEST LAB PAGE WITH THE `[ollama_status]` BANNER + EMBEDDED PRO SPA). **BLUEPRINT PIN AUTO-DISCOVERY** (PR #6674) — THE GENERATOR PICKS THE NEWEST COMPLETE BUNDLE ZIP AND THE BUILD-ASSETS WORKFLOW REGENERATES THE BLUEPRINT WITH EVERY BUILD; `cron_monitor="0"` ON THE DEMO'S PRO SPA PAGE (PR #6666); README DEMO BUTTON (PR #6673); NEW `docs/user-guides/playground-demo.md` WALKTHROUGH (PR #6671). **PRO SPA FIXES** — `[nvoos_pro_spa cron_monitor="0"]` NO-OPS THE BLOCKING SSE CRON-STATUS STREAM + REST POLL (PR #6665); EMBEDDED MODE SEEDS THE MODEL STORE FROM THE ASSISTANT'S REAL CONFIG INSTEAD OF HARDCODED `gpt-4o` (PR #6672). **TOKEN-TRACKING TABLE HARDENING** (PR #6669) — VERIFY-THEN-VERSION, HOURLY RETRY BACKOFF, QUIET FAILURE, GRACEFUL READS FOR SQLITE-BACKED ENVIRONMENTS; PORTED 1:1 TO `nvoos-content-graph-ai`. **RESULT-DELIVERY DEDUPE** (PR #6661) — `delivery_safe_data()` STRIPS THE DUPLICATED RESPONSE COPY + `assistant_id`/`is_agentic` METADATA; SUMMARY/SMS PREFIX DEDUPE; NO EMPTY `## Details`. **`[ollama_status]` BANNER UNFROZEN** (PR #6668) — FOOTER-ENQUEUED CHECKER REPLACES THE TEXTURIZE-MANGLED INLINE SCRIPT. **PORTABILITY COVERAGE GUARDS REPAIRED** (PR #6645) — PRESET ENTRIES + 9 AJAX TESTS + REGENERATED MANIFESTS. **SKILLS** — NEW 59TH CODING-TIME SKILL `mcp-ai-wpoos-playground-demos` (PR #6664); UPDATES SKILL GAINS THE PR DEFERRED-ITEM SWEEP TRACK C (PR #6656). **DOCS HUB 0.4.7** (PRs #6659/#6667) — THIRD WP.ORG REVIEWER PASS: INVALID PHP HEADER REMOVED, REBUILD CRON ON `init`, DEACTIVATION CLEANUP, THIRD-PARTY + EXTERNAL SERVICES DISCLOSURES, 0 BLOCKING PLUGIN CHECK ERRORS. TOOL COUNT: ~306 BASE + ~1,279 PRO (~1,585 TOTAL; UNCHANGED — NO TOOL REGISTRATIONS IN-WINDOW). STALE 1.1.80 BUILD ZIPS REMOVED (30 FILES) + SUPERSEDED DOCS-HUB 0.4.6 ZIP REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + NEW `docs/user-guides/playground-demo.md`.

> **SEPTEMBER 17, 2026 UPDATE (v1.1.81):** SHOPIFY-UCP, FLOWHUB, CRM & FINANCIAL-RESILIENCE RELEASE. **SHOPIFY TOOLS ARE UCP CATALOG MODE-AWARE** (PR #6634) — STOREFRONT/GLOBAL CONNECTIONS DRIVE LIVE `search_catalog`/`lookup_catalog`/`get_product` QUERIES (BUYER `context`, CURSOR PASSTHROUGH, CLAMPS 250/50/10, ZERO CACHING PER UCP GUIDELINES); ADMIN-ONLY TOOLS REFUSE CATALOG CONNECTIONS WITH AN ACTIONABLE HINT; `remote_shopify_connection` VALIDATES UCP MODES VIA THE MCP `tools/list` HANDSHAKE. **SHOPIFY PRODUCT IMAGE CARDS** (PR #6638) — `images[]` + CHAT-RENDERED MARKDOWN CARD ON EVERY PRODUCT-RETURNING PATH (10-CARD CAP; SHARED NORMALIZERS TRAIT). **FLOWHUB REMOTE SITES RESOLUTION** (PR #6635) — SHARED RESOLVER CHAIN (EXPLICIT `connection_id` → TOOLKIT SETTINGS → SYNC CONNECTIONS → FIRST ENABLED) + **CONNECTION PROXY HONORED** IN LIVE TOOLS (PR #6637). **JOBNAVIGATOR CRM ADOPTION** (PR #6636; CG PRO PORT #6640) — 5 NEW PRO TOOLS (`bulk_move_deal_stages`, `record_crm_reply`, `get_crm_handover`, `get_pipeline_digest`, `create_tracked_link`), MACHINE-READABLE DEAL STAGE HISTORY, LEAD DEDUP + CANONICAL COMPANIES, REPLY SIGNALS, WON-DEAL LEAD RELEASE. **GMAIL REPLY POLLER + PIPELINE DIGEST RECIPE** (PR #6641) — CRON-DRIVEN INBOUND REPLY CLASSIFICATION WITH SENTIMENT + OPTIONAL STAGE ADVANCEMENT. **OPENTERMINAL FINANCIAL RESILIENCE** (PR #6639) — 8 NEW PRO TOOLS (`market_screener`, `macro_data_fetcher`, `economic_calendar_fetcher`, `earnings_calendar_fetcher`, `options_chain_fetcher`, `crypto_market_data`, `portfolio_transaction_log`, `price_alerts`), PROVIDER FALLBACK CHAINS + STALE-WHILE-REVALIDATE CACHING, KEYLESS AUTH, TECHNICAL INDICATORS. **MULTI-RECIPIENT RESULT-DELIVERY EMAIL** (PR #6643) — SANITIZED, DEDUPED, FANNED OUT VIA NODEMAILER + `wp_mail`. ALL SHOPIFY/CRM/FINANCIAL CHANGES PORT BYTE-IDENTICAL TO `nvoos-content-graph-pro`. TOOL COUNT: ~306 BASE + ~1,279 PRO (~1,585 TOTAL; +13 PRO). STALE 1.1.79 BUILD ZIPS REMOVED (30 FILES) + SUPERSEDED DOCS-HUB 0.4.3/0.4.4/0.4.5 ZIPS REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE + NEW `docs/developer/crm-toolkit-jobnavigator-adoption-plan.md` + `docs/project/plans/financial-toolkit-openterminal-lessons-plan.md`.

> **SEPTEMBER 15, 2026 UPDATE (v1.1.80):** PORTABILITY, SHOPIFY-CATALOG & SECURITY-OPERATIONS RELEASE. **ASSISTANT EXPORT/IMPORT ACROSS ALL SURFACES** (PR #6628) — ONE CANONICAL ENGINE, `nvoos-assistant` JSON BUNDLES (FORMAT_VERSION 1) FROM WP-CLI, REST (`POST /mcp-ai/v1/assistants/export|import`), ADMIN IMPORT/EXPORT PAGE + 3 NEW BASE TOOLS (`export_assistant`, `import_assistant`, `duplicate_assistant`) + PRO `export_assistant_blueprint`; CREDENTIAL HASHES NEVER EXPORTED, STRIPPED FROM IMPORTS; BACKUP PROVIDER NOW SHARES THE DENYLIST. **SECURITY CENTER USAGE MONITOR SUB-TAB** (PR #6632) — SEVERITY-TIERED VIOLATION TRIAGE LOG, MONITOR STATUS CARDS, SHUTDOWN RECOVERY, EDITABLE CONFIG, REST CLEAR ROUTES (`/security/clear-violations`, `/security/clear-shutdown`); NOTICE DEEP-LINKS + SHOWS LATEST VIOLATION; SANITIZE-CLOBBER BUG + MALFORMED-PATTERN HARDENING FIXED. **SHOPIFY UCP MODES** (PRs #6624/#6630) — KEYLESS STOREFRONT + GLOBAL CATALOG MODES REPLACE THE DEPRECATED REST CATALOG API (PUBLIC `/ucp/agent-profile` ROUTE, CCT SYNC REJECTED) ON PRO + CG PRO (BYTE-IDENTICAL PORTS); **REST CATALOG 401s FIXED** + JETENGINE SYNC GATE UNIFIED WITH SYSTEM STATUS (PR #6623). **WP-CLI REPAIRED + STREAMING** (PRs #6625/#6626) — `provider list`/`chat` NO LONGER FATAL ON PHP 8+; `chat --stream` STREAMS TOKEN-BY-TOKEN. **WHATSAPP WEBHOOK SELF-TESTS** (PR #6622) — VERIFICATION/SIGNATURE/SUBSCRIPTION CHECKS ON REMOTE SITES. **OKF EDITOR CONTEXT PRESERVED ON SAVE** (PR #6631). **SKILLS** (PRs #6627/#6629) — AGENT SKILLS VERIFIED AGAINST THE REAL PLUGIN SURFACE + NEW `design-brand-assistant-provisioning` SKILL; TEMPLATE WPCS CLEAN. **DOCS HUB COLORS** (PR #6621). TOOL COUNT: ~306 BASE + ~1,266 PRO (~1,572 TOTAL; +3 BASE +1 PRO). STALE 1.1.78 BUILD ZIPS REMOVED (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 13, 2026 UPDATE (v1.1.79):** CHECKOUT-HARDENING-TAIL & SECURITY RELEASE. **IMAGING SYMLINK HARDENING** (PR #6616) — STUDY DELETION REMOVES LINKS AS LINKS AND NEVER FOLLOWS THEM; REALPATH CONTAINMENT PER ENTRY; NEW `study_delete_link_failed` / `study_delete_outside_storage_blocked` AUDIT EVENTS (BASE+PRO + BYTE-IDENTICAL CG PRO PORT). **CONTENT GRAPH 1.0.8** — STRIPE PAYMENT ELEMENT BILLING-ADDRESS MODE `never` → `auto` (NON-EU PURCHASES NO LONGER DIE WITH `IntegrationError`); `/payments/session` REFUSES CHARGEABLE SESSIONS WHEN ALREADY LICENSED (NO DOUBLE CHARGES). **CHECKOUT API 0.1.2** — VENDOR-SIDE BUYER LICENSE EMAILS FROM THE WEBHOOK + `/verify` PATHS (`email_sent_at` DB v4 → v5); STATEMENT-DESCRIPTOR 424 FIXED VIA `statement_descriptor_suffix` (PR #6613); STRIPE ACCOUNT-SWITCH CREATE-PRODUCT FIX (PR #6611). **DOCS HUB 0.4.5 → 0.4.6** (PRs #6615/#6617) — SECOND WP.ORG REVIEWER PASS + FULL 18-GUIDELINE PASS, 0 BLOCKING PCP ERRORS. **CONTENT-GRAPH WP.ORG READINESS** (PRs #6609/#6612/#6619) — SELLER-OF-RECORD COPY, PRICE NOTE, PACKAGING TRI-SYNC. **TOOLKIT SLASH TEST REPAIR** (PR #6618). TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.77 BUILD ZIPS REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 12, 2026 UPDATE (v1.1.78):** SLASH-COMMAND, MODEL-RESTORATION, CHECKOUT-HARDENING & LEGAL-CONSOLIDATION RELEASE. **SLASH COMMANDS REWORKED AS DECLARATIVE TOOL WRAPPERS** (PR #6604) — ~76 PLACEHOLDER COMMANDS PURGED; 36 COMMANDS ACROSS 15 TOOLKITS EXECUTE THROUGH THE REAL TOOL REGISTRY VIA A NEW TOOL ADAPTER (CAPABILITY GATES, VALIDATION, SANITISATION, CANONICAL ENVELOPE LIVE IN THE TOOL LAYER) + NEW `slash.*` MCP PROMPT BRIDGE (`prompts/list`/`prompts/get`) WIRED INTO THE PER-TOOLKIT MCP SERVERS; ALL 19 BUILT-IN WORKFLOWS RE-CHAINED. **DEEPSEEK V4 PRO RESTORED** (PR #6608) — ACTIVE AGAIN ACROSS ALL TRACKS ($0.66/$1.98 OFF-PEAK; MIGRATION MAP UNMAPPED); CONTENT GRAPH AI MIRROR → CATALOG V2026.09.10 WITH CORRECTED USAGETRACKER PRICING; LIB/CORE MIRRORS ALIGNED. **CHECKOUT HARDENING** (PRs #6597/#6598/#6603) — ASSET CACHE-BUSTING BY FILE MTIME (`Schema::assetVersion()`; FIXES THE INVISIBLE 1.0.7 HOTFIX), VENDOR-SESSION PRICE SYNC WITH A $34.99 FALLBACK DEFAULT, MINIMALIST MODAL RESTYLE. **DOCS HUB 0.4.3 → 0.4.4** (PR #6606) — ALL WP.ORG REVIEW FINDINGS FIXED (SEARCH CONTEXT-SOURCE FILTERING, SOURCE-CODE SECTION, SYMLINK-SAFE DELETION, STAGING-TRANSIENT ISOLATION, SITEMAP SLUG LEAK), 0 BLOCKING PCP ERRORS. **LEGAL CONSOLIDATION** (PRs #6599/#6605/#6607) — UNIFIED TOS, ALIGNED API-LICENSES, TWO-ENTITY SELLER MODEL (NV DIGITAL UNLOCKED LLC SELLS + RUNS THE MARKETPLACE; NV DIGITAL SOLUTIONS DEVELOPS/OWNS IP/SERVICES). **CONTENT GRAPH 1.0.7 RELEASED** WITH WP.ORG 18-POINT SIGN-OFF. TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.76 BUILD ZIPS REMOVED (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 11, 2026 UPDATE (v1.1.77):** MODEL-REFRESH, BASE+PRO & CHECKOUT-LAUNCH RELEASE. **DEEPSEEK V4.1 FLASH CATALOG REFRESH** (PR #6555) — NEW `deepseek-flash` (VISION, $0.15/$0.60 OFF-PEAK); V4 FLASH + V4 FLASH VISION EXP RETIRED; V4 PRO DEPRECATED (SUNSET 2026-09-14, FALLBACK `deepseek-flash`); MIGRATION MAP REWRITES ALL SIX LEGACY DEEPSEEK IDS; **PEAK/OFF-PEAK PRICING** LANDS IN THE COST CALCULATOR (`PEAK_WINDOWS`, `is_peak_time()`, `calculate_cost_at()` — LEGACY `calculate_cost()` TIME-INDEPENDENT). **KNOWLEDGE GRAPH COMPANION PRESET** (PR #6570) — FEATURED, AUTO-SELECTED WHEN A CONTENT GRAPH IS DETECTED, 20 BASE TOOLS + 14 `graphify_*` TOOLS WHEN ENABLED. **BASE+PRO GATING FIXED** (PR #6561) — PRO TOOLKITS NOW LOAD IN BASE+PRO INSTALLS (ALL 21 INIT GATES + ~550 TOOL GATES); NEW 15-TEST `tests/basepro/` MATRIX + CI JOB. **PRO WP-CLI LOAD-ORDER GUARD** (PR #6585) — NO MORE `WP_MCP_AI_PATH` FATAL WHEN PRO ACTIVATES FIRST. **MEMORY CCT PHANTOM SLUG FIXED** (PR #6591) — GRAPHIFY + RETENTION READ CANONICAL `ai_agent_memories` (SWEEPS, CAPS, PRUNING, HEALTH STATS WORK). **CHECKOUT LAUNCH COMPLETE** (PRs #6568/#6571/#6573/#6587–#6594) — CHECKOUT API **0.1.0 → 0.1.1** (BOOLEAN SERIALIZATION FIX, 424/502 CONTRACT, CONNECTION TEST, `GET /health`); CONTENT GRAPH **1.0.6 → 1.0.7** (CCT SOURCES + STATUS NOTES, TRUST MODAL, STRIPE ELEMENT + RELEASE-TAG FIXES). **SECURITY** — SHARP/NODEMAILER/JOI/POSTCSS-SELECTOR-PARSER BUMPS (#6592); BUILD PUBLISH RACE FIX (#6593). **WAVE G** (PRs #6551–#6584) — LAW-FIRM, CRE-DEBT, QUIZ, ECA, CHAT-CHANNELS COMPLETE; PLACES STARTS. TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.75 BUILD ZIPS REMOVED (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 10, 2026 UPDATE (v1.1.76):** SCHEDULED-DELIVERY, CHECKOUT-LAUNCH & ECOSYSTEM-PORT RELEASE. **CHAT DELIVERY FULL REPORT + PER-CHANNEL FORMATS** (PR #6525) — ALL CHAT CHANNELS SUPPORT THE `full` TEMPLATE WITH PER-CHANNEL `format` (TELEGRAM `html`/`markdown`/`markdown_v2`/`plain` VIA `send_telegram_message` + BOT API PARSE MODE; WHATSAPP/SLACK/DISCORD/TEAMS `markdown`/`plain`; MESSENGER/GOOGLE CHAT `plain`); **DUPLICATE-SUMMARY FIX** (PR #6548) — `full` TEMPLATES NO LONGER PRINT THE ASSISTANT HEADER TWICE. **COMIC CREATION TOOLKIT TOGGLE REGISTERED** (PR #6512) — THE 12-TOOL TOOLKIT CAN FINALLY BE ENABLED. **CHECKOUT LAUNCH SERIES** (PRs #6507/#6520/#6523/#6550) — REQUIRED TOS/REFUND CONSENT + BUYER EMAIL, EU BILLING-ADDRESS BLOCK (`buyer_country`), STRIPE PRODUCT/PRICE METADATA + STATEMENT DESCRIPTOR, MANUAL-INSTALL-FIRST, AND THE FULL `docs/legal/` SET (PRIVACY, AUP, CLICKWRAP, COMPLIANCE CHECKLIST, UPDATED TOS). **PLAYBOOK SEEDER IDEMPOTENCY** (DIRECT COMMIT) — CONTENT HASH IGNORES THE PER-SECOND `Generated:` HEADER. **SECURITY SWEEPS** (PRs #6515/#6532/#6546) — 11 DEPENDABOT ALERTS CLOSED (TIPTAP, MULTER, CSV-PARSE, REACT-ROUTER-DOM, SVGO CVE-2026-84370, HONO, VITEST) + SCHEDULE-ANYTHING-SPA BUILD UNBLOCKED; DOCS-HUB WP.ORG ZIP STOPS SHIPPING DEV MARKDOWN (#6504). **WAVE F2 COMPLETES TEN `nvoos-content-graph-pro` CLUSTERS** (PRs #6505–#6549) — SITE-CREATOR (33 TOOLS), DOCUMENT-GENERATION, REGULATORY-REGISTRATION, HEALTHCARE (9 BATCHES), LAW-FIRM, IMAGE-PRODUCTION, COMIC-CREATION, DJ-MANAGEMENT, AI-TOOL-BUILDER, ARCHITECT-AGENT, ARCHITECTURAL-DESIGN. **NEW `mcp-ai-wpoos-ecosystem-port` SKILL — CODING-TIME SKILLS 55 → 56.** TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.74 BUILD ZIPS REMOVED (30 FILES). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 9, 2026 UPDATE (v1.1.75):** SCHEDULED-DELIVERY & ECOSYSTEM-PORT RELEASE. **TELEGRAM BROADCAST CREDENTIALS FIX** (PR #6482) — INLINE CREDENTIALS STORED AS JSON STRINGS NO LONGER FATAL THE ARRAY-TYPED BROADCAST TOOL (`normalize_channel_credentials()` DECODES/REJECTS; PER-CHANNEL `failures` REPAIR SAVED SCHEDULES; REAL REMOTE SITES SCHEMA MAPPING WITH DECRYPTED `api_key`/`token`). **SCHEDULED DELIVERY CREDENTIAL FALLBACK** (PR #6488) — NEW TIER-4 FALLBACK RESOLVES THE FIRST ENABLED REMOTE SITES CONNECTION OF THE CHANNEL TYPE (ASSISTANT-ASSIGNED PREFERRED); BROADCAST CAPABILITY WAIVED FOR THE INTERNAL `pro_schedule_manager_result_delivery` CONTEXT ONLY; `create_pro_schedule`/`update_pro_schedule` + `POST /mcp-ai-pro/v1/schedules` ACCEPT `result_delivery`; DIAGNOSTICS NEVER CARRY SECRETS. **CONTENT GRAPH MEMORY BRIDGE + NV OOS COMPLETE CHECKOUT** (PR #6486) — MEMORIES PROJECT INTO THE STANDALONE GRAPH BEHIND A NEW `wp_mcp_ai_wake_up_context_graph_retriever` FILTER SEAM; THE CHECKOUT SELLS THE COMPLETE BUNDLE (BASE + PRO) WITH A CONFLICT GUARD; NVOOS-CONTENT-GRAPH **1.0.4 → 1.0.6**. **WAVE F2 COMPLETES THE FINANCIAL-PLANNING, SOCIAL-MEDIA, AND MCP-SERVERS TOOLKIT PORTS** IN `nvoos-content-graph-pro` (16 + 32 TOOLS, ALL 33 MCP SERVERS) PLUS REMOTE-SITES/VIDEO-PRODUCTION/ANALYTICS/MULTILINGUAL/CLOUDWAYS/DJ-MANAGEMENT/IMAGE-PRODUCTION SLICES (PRs #6476–#6502). TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.73 + CONTENT-GRAPH 1.0.4 BUILD ZIPS REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 8, 2026 UPDATE (v1.1.74):** CALENDAR, SCHEDULING & ECOSYSTEM-PORT RELEASE. **GOOGLE CALENDAR DATE-QUERY FIX** (PR #6460) — EVERY QUERY VALUE IS `rawurlencode()`D BEFORE `add_query_arg()` (THE RAW `+` IN RFC3339 OFFSETS WAS DECODED AS A SPACE, 400-ING ALL `time_min`/`time_max` QUERIES); `calendar.freebusy` JOINS THE STANDARD SCOPE PROFILE (NEW GRANTS ONLY). **RESULT DELIVERY EMAIL FORMATS** (PR #6465) — NEW `WP_MCP_AI_Markdown_Converter` (ESCAPED + `wp_kses`-ALLOWLISTED + PROTOCOL-ALLOWLISTED LINKS; RAW ASSISTANT HTML NEUTRALIZED) + PER-CHANNEL `format` SETTING (`both` DEFAULT | `html` | `markdown`), NODEMAILER MULTIPART + `wp_mail` FALLBACK. **SCHEDULE MANAGER ASSISTANT-PROMPT EDITING** (PR #6469) — EDIT MODAL SHOWS/UPDATES THE PROMPT FOR `assistant_run` SCHEDULES; `update_pro_schedule` ACCEPTS `assistant_config` VIA MCP. **WAVE F2 COMPLETES THE PM + CALENDAR-BOOKING TOOLKIT PORTS** IN `nvoos-content-graph-pro` (PRs #6450–#6472). **TEST/CI** — PERF-SUITE MCP-ABILITIES FAILURE FIXED PROCESS-WIDE IN `tests/bootstrap.php` (#6470, SUPERSEDES #6464); CONTENT-GRAPH-PRO EXCLUDED FROM THE ROOT WPCS GATE (#6457). TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.72 BUILD ZIPS REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 8, 2026 UPDATE (v1.1.73):** WOO TOOL UPGRADES & ECOSYSTEM-PORT RELEASE. **`bulk_update_products` VARIABLE-SCOPE EXPANSION** (PR #6447) — NEW `scope` ARG (`all` DEFAULT | `product` LEGACY) EXPANDS PRICE/STOCK FIELDS FROM VARIABLE PARENTS TO VARIATIONS AND GROUPED PARENTS TO CHILDREN VIA `resolve_update_targets()`, RE-SYNCS VARIABLE PARENTS, AND REPORTS `targets[]` PER INPUT ID (+ `scope`/`updated_targets` KEYS; STATUS/FEATURED/CATEGORY/TAG ALWAYS APPLY TO THE SELECTED PRODUCT). **`update_woo_product_qty` `notify` FLAG** (PR #6448) — DEFAULT `true`; `false` SUPPRESSES LOW/NO-STOCK EMAILS FOR THE WRITE VIA `finally`-SCOPED `woocommerce_should_send_*` FILTERS (THE `woocommerce_*_stock` ACTIONS STILL FIRE). **ASYNC JOB QUEUE TABLE BOOTSTRAP FIX** (PR #6423) — THE QUEUE CLASS NOW BOOTS IN TIME TO CREATE ITS TABLE (ACTIVATION + FIRST-LOAD SELF-HEAL; `get_queue_stats()` FAILS SOFT), ENDING THE MISSING-TABLE SQL FLOODS. **COMIC READER 0.2.0 → 0.5.0** KOMPA-PARITY UPGRADE (PR #6402). **ECOSYSTEM WAVE F2** (PRs #6397–#6445, #6449) — NEW `nvoos-content-graph-pro` STANDALONE ADDON (V1.0.0) WITH BYTE-IDENTICAL PRO CRM + E-COMMERCE PORTS (43 E-COMMERCE TOOLS); **DOCS HUB 0.4.3** WP.ORG PREP. **DOCS/TOOLING** — NEW `mcp-ai-wpoos-wporg-submission` SKILL (SKILLS → 55) + PLUGIN-CHECK GATE REPAIR (#6418); USE-CASES REV 3.0 (#6443); BROKEN-LINK FIXES (#6446); SYNC WORKFLOWS (#6439). TOOL COUNT UNCHANGED: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE COMIC-READER 0.2.0 + DOCS-HUB 0.4.2 BUILD ZIPS REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 7, 2026 UPDATE (v1.1.72):** E-COMMERCE & ECOSYSTEM-PORT RELEASE. **TWO NEW WOO TOOLS** (PR #6388) — `update_woo_product_price` (REGULAR/SALE, ALL PRODUCT TYPES) + `update_woo_product_qty` (STOCK + MANAGEMENT) ON A SHARED `WP_MCP_AI_Woo_Price_Qty_Updater` TRAIT (ALSO USED BY `bulk_update_products`). **SCHEDULED SYNC FIX** (PR #6386) — EZuite/FlowHub SCHEDULED SYNCs DELIVER THEIR ASSIGNED CONNECTION ID (THE SCHEDULED ACTION WAS DROPPING IT). **PRO UPDATE VENDOR INTEGRITY** (PR #6338) — "Update Pro Now" VERIFIES THE PRO PACKAGE'S `vendor/` BEFORE/AFTER UPDATING (NO WHITE-SCREENS). **CONTAINER BINDING FIX** (PR #6339) — `tool_registry` RESOLVES THE LIVE SINGLETON ON EVERY `get()`. **DEPENDENCY SECURITY** (PR #6365) — `browserslist` + `qs` PATCHED ACROSS ALL SEVEN LOCKFILES (12 DEPENDABOT ALERTS). **GPT-IMAGE-2 EVERYWHERE** (PR #6332) — OPENAI IMAGE DEFAULT ALIGNED ACROSS ALL THREE SETTINGS LAYERS. **ECOSYSTEM PORT WAVES** (PRs #6330–#6387) — WAVE D8 CLOSES THE STANDALONE TOOL-EXECUTION GAP IN CONTENT GRAPH AI; WAVE E6 PORTS SHADOW/MARKUP/PAPER STORE/OKF/CRAWLER/OOS-BRIDGE INTO THE AI ADDON; THE PLATFORM ADDON CLOSES WAVES E2/E3/E5/E1/E4 + E-UI-1/2/3 ADMIN SCREENS; `nvoos-content-graph` HARDENED FOR WP.ORG. TOOL COUNT: ~303 BASE + ~1,265 PRO (~1,568 TOTAL). STALE 1.1.70 + 1.1.71 BUILD ZIPS REMOVED. UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.

> **SEPTEMBER 5, 2026 UPDATE (v1.1.71):** RATE-LIMIT, MODEL-CATALOG & ECOSYSTEM. **REST RATE-LIMIT UNLOCK** (PR #6322) — `check_rate_limit()` NOW USES FIXED-WINDOW ACCOUNTING (HONEST REMAINING-TIME `retry_after`, NO INFINITE SLIDE; LEGACY TRANSIENTS NORMALIZED) AND FIRES `wp_mcp_ai_rest_request_rate_limit_exceeded` SO THE RESTRICTION REGISTRY FLAGS BLOCKED USERS INTO THE RESTRICTIONS TAB + TOKEN MANAGER WITH THE LIFT BUTTON (LIFT CLEARS THE REQUEST WINDOW; GUEST IP-KEYED BLOCKS EXPIRE ON THEIR OWN). **MEMPALACE WING-SCOPE ENFORCEMENT** (PR #6327) — `matches_wake_filters()` APPLIES `wing`/`room` EXCLUSIONS (GRAPHIFY ANCHORS ONLY BOOST, NEVER EXCLUDE). **CHECKOUT API INTO THE PIPELINE** (PR #6315) — ADDON BUILD ZIP + MAIN-SUITE TESTS; TOKEN/CRYPTO CLASSES USE `wp_salt()` (NO RAW SALT CONSTANTS). **CONNECTORS LINKS** → `options-connectors.php` (PR #6314). **SEPTEMBER 2026 MODEL CATALOG** (PR #6328) — 228 MODELS (GPT-5.6 FAMILY, GPT-6-ASTRA, GPT-IMAGE-2, CLAUDE-OPUS-5, GEMINI-3.6/3.7/3.8-FLASH, KIMI-K3), RETIRED DEEPSEEK/GEMINI-3.1-FLASH/IMAGEN-4 IDs WITH MIGRATION-MAP SUCCESSORS, PRICING DRIFT FIXES, NEW DEFAULTS (`gemini-3.6-flash`, `gpt-image-2`, `kimi-k3`). **CONTENT GRAPH ECOSYSTEM** — STANDALONE PLUGIN 1.0.4 VISUAL EXPERIENCE (THEME ENGINE, APPEARANCE TAB, SVG GLYPHS, EXPLORER CHROME, EDGES ROUTE, EXPORT, CHECKOUT FALLBACK, PR #6318); CONTENT GRAPH AI ASSISTANT-BUILDER BLOCKS + SETTINGS SHELL (PRs #6316/#6317); PLATFORM WAVE E2 QUEUE LAYER (ASYNCJOBQUEUE → QUEUEMANAGER → JOBQUEUEMANAGER → DEADLETTERQUEUE, PRs #6319–#6321/#6325). **NEW `mcp-ai-wpoos-updates` SKILL** — CODING-TIME SKILLS 53 → 54 (PRs #6323/#6324). TEST-SUITE SKILL → 40 PATTERNS. STALE 1.1.68 + 1.1.69 BUILD ZIPS REMOVED. TOOL COUNT UNCHANGED: ~303 BASE + ~1,263 PRO (~1,566 TOTAL). UPDATED DOCS: THIS PLAN, README/CHANGELOG/readme.txt/QUICK_REFERENCE.
>
> **SEPTEMBER 5, 2026 UPDATE (v1.1.70):** HOST-HARDENING & TEST-SUITE STABILITY. **EXEC-DISABLED HOST HARDENING** (PR #6295) — CANONICAL `wp_mcp_ai_check_nodejs_available()` / `wp_mcp_ai_get_nodejs_version()` HELPERS (EXEC-FIRST, PROCESS-SERVICE FALLBACK) IN SIX PRO ADMIN PAGES + OCR CLI HELPERS WITH GUARDED `proc_*` CALLS + `max(0, …)` CLAMPS REPLACING `absint()` IN SEVEN CPT/SETTINGS SANITIZERS. **FIFTH PHPUNIT REPAIR WAVE** (~29 TEST PRs, CI RUNS 91006542428 + 91771001271) CLOSED EVERY REMAINING CLUSTER AND CARRIED GROUPED PRODUCTION FIXES: TRANSCRIPT `attachments` METADATA PRESERVED + MODEL-WINDOW-CAPPED TOKENS (#6280), DASHBOARD EVENT-SLUG TOLERANCE (#6281), VALIDATED `web_search` PROFESSION TAGS (#6282), PRESET FIXES (#6283), MESH URL PRE-VALIDATION (#6285), GUEST MEMORY BUCKET (#6286), JETENGINE `JET_ENGINE_VERSION` GATES + PHYSICAL CCT-TABLE PROBE + JFB PARAMS + CACHED PRO TOOL MAP (#6296/#6300), COMPLEXITY ROUTING RESTORED + PROVIDER-PREFIXED SLUG LIMITS (#6298/#6306), STRUCTURAL AUTH0 AUDIENCE VALIDATION + ACTING-USER PERMISSION CHECKS (#6301/#6305), MARKUP REST 400s + `wp_mcp_ai_legacy_sse_enabled` FILTER + SKILL-PACK SLUG ENFORCEMENT (#6302), CLAMP SANITIZERS + TERMINATE SEAM (#6303), ELEMENTOR EDITOR DETECTION (#6304), AGENTIC LOG EVENTS + MS TRACE DURATIONS (#6308), WEBHOOK IDS + SETTINGS-BLOB FALLBACK + ACTING-USER CHART GATING + SOCIAL-PUBLISH DATE RESET + PSO INFLECTIONS + H1–H6 ALLOWLIST + SCHEMA `required` (#6311), CURRICULUM EXPORTER EMPTY-STRUCTURE SKIPS (#6293). TOOL COUNT UNCHANGED: ~303 BASE + ~1,263 PRO (~1,566 TOTAL). UPDATED DOCS: THIS PLAN, CI-TRIAGE-91006542428 + CI-TRIAGE-91771001271 (NEW), TEST-SUITE SKILL BOARD (COMPACTED), README/CHANGELOG/readme.txt/QUICK_REFERENCE.
>
> **SEPTEMBER 4, 2026 UPDATE (v1.1.69):** AI-VISION & ADMIN-COMPAT. **PRO VISION ANALYSIS TOOLKIT** (PR #6267) — NEW `analyze_image_objects` TOOL DETECTS AND COUNTS OBJECTS PER CATEGORY (HF OWLv2 / OLLAMA `detection`, JSON-ENFORCED VLM `vlm`, HYBRID LABEL NORMALIZATION, `annotate=true` GD BOUNDING-BOX ATTACHMENT) BEHIND A NEW NV OOS → VISION ANALYSIS SETTINGS PAGE (OFF BY DEFAULT, SSRF-GUARDED). **TAGDIV ADMIN COMPAT** (PRs #6266/#6278) — SITEKIT TOOLS RETURN STRING CAPABILITY-FLAG ARRAYS (THE UNDEFINED `CAPABILITY_CAN_USE_IF_ADMIN` CONSTANT CRASHED THE TOOLS METABOX), SORTABLE FALLBACK PRINTS WHENEVER `td_wp_admin` IS ENQUEUED, MEDIA CHAIN AS DIRECT HEAD TAGS, METABOX CSS HOISTED. **DEEPSEEK EMPTY-SCHEMA 400 FIX** (PR #6272) — `properties: {}` NEVER `[]` ACROSS 29 FILES + LEGACYADAPTER OBJECT-MAP PRESERVATION. **ZIPSLIP GUARD REVIVED** (PR #6270) — `count( $zip )` REPLACES PHP 8.X-NONEXISTENT `ZipArchive::$num_files` IN ALL FIVE ENTRY LOOPS. FIXES: RATE-LIMITER REAL-VERB CLASSIFICATION + SEPARATE NEFARIOUS COUNTER + DUAL-SHAPE CHAT HOOKS (#6265), SHORTCUT FATAL CONTAINMENT (#6271), MODEL CATALOG (GPT-4O 128K, GEMINI VIDEO-CAPABLE TYPO, ACTIVE STATUS, QWEN ENTRIES, #6274), SETTINGS-SAVE CACHE-SUSPENSION RESTORE (#6277). FOURTH PHPUNIT REPAIR WAVE (~9 TEST PRs). TEST-SUITE SKILL → 37 PATTERNS. TOOL COUNT: ~303 BASE + ~1,263 PRO (~1,566 TOTAL). UPDATED DOCS: THIS PLAN, VISION-ANALYSIS PROPOSAL + TOOLKIT DOC, README/CHANGELOG/readme.txt/QUICK_REFERENCE.
>
> **SEPTEMBER 3, 2026 UPDATE (v1.1.68):** FRONT-END SURFACES & STABILITY. **PRO SPA v2 SHORTCODE** (PR #6256) — `[nvoos_pro_spa]` EMBEDS THE PRO CHAT SURFACE ON THE FRONT END IN CHAT-FIRST EMBEDDED MODE (THREADS, DRAWERS, TOOL SHORTCUTS, OKF DRAWER; ROUTER-FREE; OPTIONAL GUEST MODE). **HERMES DASHBOARD FLEET EXTENSIONS** (PR #6249) — NEW TOP-LEVEL `extensions/` TREE (FLEET MONITORING + CONTROL PLANE, BACKUP-DOWNLOAD, EXTERNAL-APP-TAB, MCP-TOOL-SHORTCUTS). **STALE NONCE SELF-HEAL** (PR #6225) — `GET /mcp-ai/v1/session/nonce` MINTS A FRESH SESSION-BOUND NONCE (NO-CACHE), ENDING "COOKIE CHECK FAILED" 403s. **DOCS HUB 0.4.2** (PRs #6246/#6253) — IN-APP LINK RESOLUTION, GITHUB-SLUGGER-EXACT ANCHORS, DIR-RELATIVE "ACCEPT FIX", `../` VALIDATION + SKIP REASONS, SYNC FAILURE SURFACING, EMOJI-LOADER CRASH FIX. **PROVIDERS DISABLED BY DEFAULT ON FRESH INSTALLS** (PR #6255). FIXES: CALENDAR GRANTED-SCOPES `%20` CORRUPTION (#6226), TIPTAP 3.30.4 PINS (#6250), `fast-uri` >=4.1.4 (#6244), ASSISTANT UNTRASH STATUS RESTORE (#6239), PRESET ADDITIONS (#6242), TASK-TEMPLATE AJAX (#6243), JQUERY UI SORTABLE SHIM (#6258), TPM FILTER SEAM RESTORE (#6233). THIRD PHPUNIT REPAIR WAVE (~21 PRs). STALE 1.1.67 BUILD ZIPS REMOVED. TOOL COUNT UNCHANGED: ~303 BASE + ~1,262 PRO (~1,565 TOTAL). UPDATED DOCS: THIS PLAN, PROPOSAL 033, HERMES EXTENSION PLANS, REST-API REFERENCE, README/CHANGELOG/readme.txt/QUICK_REFERENCE.
>
> **SEPTEMBER 2, 2026 UPDATE (v1.1.67):** ECOSYSTEM-EXTRACTION RELEASE. **CONTENT GRAPH AI PLATFORM v2.0.0 STANDALONE** (PR #6123) — THE EXTRACTED `nvoos-content-graph-ai-platform` ADDON NOW CARRIES ITS OWN BUSINESS LOGIC (EXTRACTION WAVES A–C + BLUEPRINTS: NAMESPACE-BRIDGED ADMIN UI, SKILL/SLASH-COMMAND/AGENT BRIDGES, PLATFORM DASHBOARD + SETTINGS REGISTRY, HARNESS ROUTER, 74-SKILL BUNDLED-SKILLS PACK, KNOWLEDGE BASE, DEDICATED PHPUNIT MATRIX). **BASE+PRO → CONTENT GRAPH ECOSYSTEM PORT, WAVE D + D-UI** (PR #6142) — THE AI RUNTIME LANDS IN `nvoos-content-graph-ai`: CHAT CORE (OPTIMIZER, CACHES, RATE LIMITER, SUMMARIZER, THREADS, ATTACHMENTS, TRANSCRIPTS, CHATKIT), PROVIDERS BEYOND THE 13 (ZAI, GOOGLE MAPS, REALTIME ×3, RABBITMQ, STDIO, FILE SERVICES), MODEL MANAGEMENT + ANALYTICS/TOKEN TRACKING, SECURITY GUARDS, AND THE ASSISTANT ADMIN PAGES (ADD/BUILD/TEST) PLUS BLOCKS/WIDGETS/GUEST TOKENS/MEMORY/CLI/MCP JSON-RPC — CONTENT GRAPH AI BUMPS **1.0.3 → 1.0.4**. **PRO GOOGLE WORKSPACE READ TOOLS** (PRs #6151/#6152): SIX NEW PRO TOOLS — GMAIL `get_gmail_message`/`get_gmail_thread`/`list_gmail_connections`/`modify_gmail_message` (DESTRUCTIVE-OPS GATED) + DRIVE `get_drive_file`/`list_drive_connections` — WITH TWO NEW CLIENTS ON THE SHARED `includes/google/` FOUNDATION. SECOND PHPUNIT REPAIR CAMPAIGN WAVE (~95 PRs, #6114–#6208) WITH GROUPED PRODUCTION FIXES (CRAWLER CONTRACT HARDENING, REST GUARDS, LLM SANITIZATION DELEGATION, VEO 5S FLOOR, DESTRUCTIVE-OPS GATE CANONICAL SETTINGS READ, WHATSAPP WEBHOOK SIGNATURE REJECTION WITHOUT AN APP SECRET, HTTP 304 CACHED-BODY RE-SERVE); TEST-SUITE SKILL REFRESHED TO 26 PATTERNS. STALE 1.1.66 BUILD ZIPS REMOVED. TOOL COUNT: ~303 BASE + ~1,262 PRO (~1,565 TOTAL). UPDATED DOCS: THIS PLAN, PLATFORM-EXTRACTION PLAN, ECOSYSTEM-PORT TRACKER/PLAN/GAP ANALYSIS, README/CHANGELOG/readme.txt/QUICK_REFERENCE.
>
> **AUGUST 31, 2026 UPDATE (v1.1.66):** TEST-SUITE & STABILITY. A ~100-PR CAMPAIGN (AUG 28–31) REPAIRED THE SINGLE-PROCESS PHPUNIT SUITE CLUSTER-BY-CLUSTER — REST ENDPOINTS, AJAX HANDLERS, PROVIDER/CLIENT SUITES, ADMIN PAGES, CHAT/CHANNEL INTEGRATIONS, CRM, PROFESSIONS/TEAMS, MULTI-AGENT ORCHESTRATION, CRON/NOTIFIER, FEDERATION, HEALTHCARE INTEROP, SECURITY, LOGGER, TRANSCRIPTS. NEW CODING-TIME SKILL `mcp-ai-wpoos-test-suite` (53 SKILLS NOW) PLUS THE `TEST-SUITE-REMAINING-FIXES-PLAN.md` TRACKER. PRODUCTION FIXES CARRIED BY THE CAMPAIGN: ASSISTANT-ACCESS CACHING (`wp_mcp_ai_assistant_access_cache_enabled` FILTER + WP_ERROR CACHING), EXPLICIT 400S FOR ATTACHMENT-SEGMENT VALIDATION ERRORS, TOKEN-TIER AUDIT LOGGING, REST PERMISSION-ALLOWLIST REFRESH, BEARER-AUTH CONTEXT SYNC, JOB-QUEUE CLOSURE SERIALIZATION, CUSTOM-TABLE QUERY GUARDS AGAINST MISSING SCHEMA, RESTORED JOB-NOTIFIER `update_status()` WITH DOT-PRESERVING JOB IDS, JOB STATUS PROMOTED TO RUNNING ON PROGRESS, WEB-SEARCH RESULT BUILDING RESTORED FOR EXA/PERPLEXITY, MEDIA TOOLKIT WP_ERROR NORMALIZATION, REMOVE BACKGROUND PATH GUARD, MEMORY-CAPTURE ENVELOPE RESTORATION, OUTPUT-BUFFER LEAK FIXES, GRAPHIC EDITOR PLUS ON WP 6.9+, PROFESSION META CLAMPING + TEAM CPT SANITIZATION, FEDERATION MESH-SYNC INIT, DEFENSIVE GRAPHIFY ADMIN LOADING. CONTENT GRAPH AI BUMPED TO 1.0.3 WITH A PERMISSION-CHECK FIX; NEW CHECKOUT API ADDON (V0.1.0, VENDOR-SERVER ONLY — STRIPE SESSION/VERIFY, LICENSE STORE, SIGNED DOWNLOADS, WEBHOOKS) PLUS THE PAID-CHECKOUT CLIENT IN THE FREE `nvoos-content-graph` PLUGIN; STALE 1.1.65 BUILD ZIPS REMOVED. TOOL COUNT UNCHANGED: ~303 BASE + ~1,256 PRO (~1,559 TOTAL). UPDATED DOCS: THIS PLAN, TEST-SUITE TRACKER, NEW SKILL, CHECKOUT API README/CHANGELOG + COMMERCE VENDOR API, README/CHANGELOG/readme.txt/QUICK_REFERENCE.
>
> **AUGUST 28, 2026 UPDATE (v1.1.65):** HARDENING & STABILITY. OPENAI REASONING MODELS (O-SERIES/GPT-5) NO LONGER RECEIVE `max_tokens`/`temperature` — `OpenAiCompatibleClient` STRIPS UNSUPPORTED PARAMETERS AND RETRIES 400 REJECTIONS WITH CORRECTED PAYLOADS; CONTENT GRAPH AI EMBEDDINGS STOP 500ING (PROVIDER/MODEL RESOLUTION, EXCEPTION GUARDS) AND GRAPH CONTEXT FALLS BACK TO KEYWORD SEARCH WITHOUT AN INDEX. MEDIA WORKER SHIPS THE OPTIONAL FULL-CRAWL4AI PROXY (`/api/crawl/full`, ENV-GATED `CRAWL4AI_FULL_URL`, SSRF-VALIDATED) + STRICT-PATH `TEMP_ROOT` ALLOWLIST. SECURITY-POSTURE FINDINGS CLOSED (ISSUE #5972): ALGORAVE TONE.JS EVAL CONFIRMATION GATE, TMA SOURCE-MAP REMOVAL, WEBHOOK `__return_true` JUSTIFICATIONS. CHAT/REST HARDENING: LEGACY ATTACHMENT PARAMETERS TOLERATED, CUSTOM MESSAGE ROLES WORK AGAIN, ORPHANED TOOL MESSAGES SILENTLY DISCARDED, SIGN-PRESERVING TRANSCRIPT PAGINATION, GOOGLE CHAT `verification_token` WEBHOOK AUTH. TOOL COUNT UNCHANGED: ~303 BASE + ~1,256 PRO (~1,559 TOTAL). UPDATED DOCS: SECURITY POSTURE, PROPOSALS 028/031, TOOL REFERENCE, THIS PLAN.
>
> **AUGUST 26, 2026 UPDATE (v1.1.64):** GOOGLE CALENDAR CONNECTION & SHARED GOOGLE SERVICES — A NEW SHARED FOUNDATION IN `includes/google/` (OAUTH SERVICE, CALENDAR API V3 CLIENT, SCOPE REGISTRY, CREDENTIAL RESOLVER, SYNC + PUSH) REPLACES FOUR DRIFTED GOOGLE OAUTH COPIES, WITH A `google_calendar` CONNECTION TYPE ON BOTH CONNECTION SURFACES AND SIX NEW PRO GOOGLE-WORKSPACE TOOLS. COMPOSIO CONNECT GAINS A VERIFIED ACCOUNT-HEALTH ENGINE + `composio_manage_accounts` LIFECYCLE TOOL PLUS HARDENING ACROSS AUTH CONFIG, LISTINGS, APP REMOVAL, AND PROXIED PROVIDER FAILURES. LOG HYGIENE: TOOL-DECLARED NON-LOGGABLE RESULT FIELDS, SECRET URL QUERY-PARAM REDACTION, AND ROLLING LOG-BUFFER COMPACTION. FIXED: VALIDATED-TOOL VALIDATION RESTORED ON SYMFONY 5.4, MCP JSON-RPC ERROR ENVELOPES + DIAGNOSTICS PAGE, PRO SPA v2 CONVERSATION SYNC, VISION-TIME TOUTS. TOOL COUNT: ~303 BASE + ~1,256 PRO (~1,559 TOTAL). UPDATED DOCS: GOOGLE CALENDAR ARCHITECTURE + API REFERENCE + IMPLEMENTATION PLAN, TOOL REFERENCE.
>
> **AUGUST 21, 2026 UPDATE (v1.1.61):** AGENT IDENTITY BRIDGING IN MEMORY STORE & RECALL — NEW `WP_MCP_AI_Agent_Identity_Resolver` CANONICALISES VIRTUAL AGENT KEYS TO THE ASSISTANT POST ID; CHAT-MEMORY RECALL MERGES ALIAS BUCKETS (`stored_under` STAMPS, `merged_sources`); MEMORY DRAWERS GAIN SCOPE CHIPS, AGENT-ID DIAGNOSTIC, SHOW-ALL-SCOPES TOGGLE, AND STORE-TRIGGERED REFRESH. OKF SKILL-KNOWLEDGE BUNDLE NOW AUTO-GENERATED FROM BUNDLED SKILLS (BOOTSTRAP + REINSTALL) — OKF TOOLS WORK OUT OF THE BOX. FIXES: `undici` PINNED TO ^7.29.0 (JSDOM COMPAT, CVE FIXES RETAINED) + CONTENT-GRAPH CI CHECKSUM DRIFT. NVOOS-CONTENT-GRAPH SHIPS A WP.ORG REVIEW REPLY + DETAILED REPORT. UPDATED DOCS: `docs/features/memory/chat-client-integration.md`, `docs/features/okf-integration.md`.
>
> **AUGUST 19, 2026 UPDATE (v1.1.59):** MEDIA WORKER v3.2.0 — NATIVE `/api/crawl/*` ENDPOINTS (SINGLE-URL MARKDOWN, BATCHED CRAWLING, LINK SCANS) WITH STATIC-FIRST TWO-TIER EXTRACTION + SSRF GUARD, CRAWL4AI-COMPATIBLE FACADE FOR `run_crawl4ai_job` REMOTE MODE, LLM EXTRACTION UTIL. RESEARCH TOOLS HARDENED — SHARED EMBEDDING-PROVIDER ABSTRACTION (NEW GEMINI EMBEDDING PROVIDER), `deep_research` PROVIDER-CHAIN RETRIES, NEW BASE TOOLS `list_terms` + `list_taxonomies`. FIXES: DOCS HUB 0.4.1 REBUILD/BROKEN-LINK STALENESS (NEW `wp_mcp_ai_plugin_updated` ACTION + VERSION-MISMATCH GUARD) AND TOOL REGISTRATION GAPS (~32 ORPHANED TOOLS REGISTERED, LEGACY AUTO-WRAP, `wp_mcp_ai_tools_init` HOOK).
>
> **AUGUST 18, 2026 UPDATE (v1.1.58):** COMPOSIO CONNECT INTEGRATION (PRO) — NEW `addons/pro/includes/composio/` SUBSYSTEM (OAUTH AUTH HANDLER, API CLIENT, TRIGGER BRIDGE, SIGNED WEBHOOK CONTROLLER) + 6 NEW BETA TOOLS (`composio_list_tools`, `composio_get_tool_schema`, `composio_list_connected_accounts`, `composio_create_connect_link`, `composio_execute_tool`, `composio_manage_triggers`) + REMOTE-SITES ADMIN/METABOX PANELS. OOS RUNTIME CONSOLIDATION PHASES 0–5.8 (TOOL-SURFACE + SECURITY-GATE PARITY, EVENT-SOURCED SESSION LOG, OPT-IN SHADOW MODE + `wp mcp-ai oos parity` CLI, CANARY ROUTING, SCOPED TOOLS + COMPACTION SEAM, PRO COMPOSITION & CHILD BINDING, TELEMETRY SINGLE-PATH). STANDALONE GRAPHIFY PLUGINS RENAMED TO CONTENT GRAPH (`nvoos-content-graph`, `-ai`, `-ai-platform` V1.0.2). FIXES: SECURITY CENTER `wp.apiRequest` (WP-API ENQUEUED ON SECURITY TAB) + `deepmerge-ts` CVE-2026-40345. NEW DOCS: `docs/features/integrations/composio-connect.md`, `docs/toolkits/composio-connect.md`, PROPOSALS 029/030, `.context/oos-engine.md`.
>
> **AUGUST 15, 2026 UPDATE (v1.1.57):** PLUGIN UPDATER REWORK — BASE-ONLY UPDATE FLOW FOR WP.ORG INSTALLS (NEW "BASE VERSION" PANEL IN SETTINGS → ADVANCED), COPY-IN-PLACE INSTALL WITH BACKUP/ROLLBACK REPLACING `Plugin_Upgrader` (ZIP FOLDER-NAME MISMATCHES NO LONGER BREAK UPDATES), PRO VERSION READ FROM PLUGIN HEADER. HERMES WEBUI CHAT REWORKED TO ASYNC SUBMIT/POLL (`/api/chat/start` + `/api/chat/stream/status`, `still_running` TIMEOUT STATUS, `HERMES_APPROVAL_MODE` GATE ANSWERS, LIVE PAYLOAD ANSWER-EXTRACTION FIX). SERVICE STATUS AI-PROVIDER DETECTION NOW USES `WP_MCP_AI_Credential_Resolver` (SETTINGS + WP 7.0 CONNECTORS + ENV + CONSTANTS) + NEW TEST SUITE. NEW `addons/fleet-operator/.context/` AGENT-CONTEXT TREE (18 FILES, 6 OPERATOR ROLES). UPDATED `docs/features/plugin-updater.md`, 2 NEW FIX-HISTORY DOCS.
>
> **AUGUST 14, 2026 UPDATE (v1.1.56):** MEDIA WORKER v3.0.0 — MULTI-TENANT SHARED WORKER MODE v2.4.0 (`SITE_TOKENS` PER-SITE ISOLATION, RATE LIMITS, ROTATION), PHASE 2 PER-SITE PROVIDER KEYS (`SITE_PROVIDER_KEYS`, USAGE COUNTERS, GROUPED TEMP TTLS, CLUSTER WARNINGS + K6 LOAD-TEST KIT), PHASE 3 OPERATIONAL SCALE (MULTISITE PER-BLOG TOKENS, USAGE REPORTER, OPT-IN REDIS RATE-LIMIT STORE, `PROVIDER_KEYS_FILE` HOT-RELOAD). ZERO-DOWNTIME TOKEN ROTATION (`WORKER_API_TOKEN_PREVIOUS`) + CANVAS v3 NAPI PREBUILDS + CLOUDWAYS READINESS + LIVE ROUTE FIXES. WORKER ROUTING EXPANSION (DOCUMENT GENERATION, OCR, FRAMES, CHARTS, EMAIL, QR/TRANSLATE/PDF, VECTORIZE — LOCAL FALLBACKS). HERMES TOOLING: WEBUI MCP SERVER, SSH BRIDGE, SKILL SYNC, ZED CONSOLE PROFILE. PROPOSALS 026/027/028.
>
> **AUGUST 13, 2026 UPDATE (v1.1.55):** MCP AGENT COMPATIBILITY (JSON-RPC ERRORS RETURN HTTP 200, LEGACY HTTP+SSE TRANSPORT, TOOL RATE LIMITER SETTINGS, RAW CREDENTIAL HEADERS, BOUNDED ASYNC POLLING). NEW HERMES FLEET OPERATOR ADDON (SCOPED `op_` CREDENTIALS, MCP TOOLS/LIST SCOPING, WP-CLI, SKILLS PACK). MEDIA WORKER v2.2.0 SECURITY HARDENING (TIMING-SAFE TOKEN, SSRF GUARD, SANDBOXED PUPPETEER, RATE LIMITING, HELMET) + `WP_MEDIA_WORKER_TOKEN` + VELOCITY DEPLOY GUIDE. RABBITMQ STATUS WIDGET FIX. DATABASE CONNECTION POOLING STANCE (PROPOSAL 023: RABBITMQ GATING, ATOMIC CONCURRENCY SLOTS, PDO PERSISTENCE, SITE HEALTH). POSTCSS >=8.5.26 (GHSA-6g55-p6wh-862q). MEDIA WORKER SUBTREE SYNC WORKFLOW.
>
> **AUGUST 12, 2026 UPDATE (v1.1.54):** POSTCSS CVE-2026-69153 FIX. MCP ASYNC TOOL RESPONSE HANDLING FIX. PLUGIN UPDATER INTEGRITY CHECK v2 (PHANTOM BRIDGE + STAT CACHE). API KEY MERGED-SETTINGS FIX ACROSS 20 RESEARCH TOOLS. 29 DESIGN-* SKILLS ENHANCED/CREATED (7 NEW PRO-TOOLKIT SKILLS, ~8,000 LINES). OKF YAML FRONTMATTER COMPLIANCE FOR ALL 44 SKILLS. README TOC ANCHOR FIXES (VS16 EMOJIS, U+26xx/U+27xx SYMBOLS). STALE v1.1.52 BUILD ARTIFACTS REMOVED.
>
> **AUGUST 12, 2026 UPDATE (v1.1.53):** SHARED ANALYTICS SERVICE (7 PLATFORM ADAPTERS, 5 DTOs, CROSS-PLATFORM NORMALIZATION). CIRCUIT BREAKER ON ALL 15 AI PROVIDER CLIENTS. CONCURRENCY GUARD + COST TRACKER + BACKPRESSURE WIRED INTO EXECUTION PIPELINE. 22 NEW DESIGN-* AGENT SKILLS SYNCED (BUNDLED SKILLS: 45→67). SSE BACKOFF RESET AND RATE-LIMIT FIXES. LOAD GUARD FATAL ERROR FIX. DOCUMENTATION CATCH-UP (CHANGELOG, README, CLAUDE.md, AGENTS.md, 6 .context/ FILES).
>
> **AUGUST 11, 2026 UPDATE (v1.1.52):** PAPER STORE REMOTE SITE SUPPORT (8 TOOLS + REST API + REMOTE TRAIT), `list_mcp_tools` DISCOVERY TOOL, REMOTE CONNECTION CPT AUTO-DISCOVERY, DESIGN SYSTEM TOOL PRESET (72 TOOLS, 13 CATEGORIES), POST-INSTALL INTEGRITY CHECK (15 CRITICAL PATHS), MCP PROTOCOL VERSION NEGOTIATION (ZED/CLAUDE DESKTOP/CURSOR COMPATIBILITY), PRO UPDATE VISIBILITY FIX, DOCKER CHMOD SUPPRESSION, SECURITY BUMPS (MULTER, NODEMAILER, SHARP). 3 NEW FEATURE DOCS.
>
> **AUGUST 11, 2026 UPDATE (v1.1.51):** ORCHESTRATION & HARNESS GAP REMEDIATION — OWASP LLM TOP 10 COVERAGE 20%→60%, EU AI ACT COMPLIANCE 17%→67%. OUTPUT GUARDRAIL, CITATION VERIFIER, MODEL INTEGRITY VERIFIER, SEMANTIC CACHE, CANARY DEPLOYMENT, RED TEAMING SCRIPTS. WORKFLOW ENGINE V2 GA. DOCUMENTATION AUDIT & GAP-FILL (12 GAPS, 6 NEW FEATURE DOCS).
>
> **AUGUST 7, 2026 UPDATE (v1.1.47):** MYSQL CONNECTION EXHAUSTION FIX (CLOUDWAYS) — CRON OVERHAUL WITH CONCURRENCY LIMITS + MEMORY CAPS + STAGGERED SCHEDULING, ACTIVATION CONNECTION THROTTLING, SERVICE STATUS REGISTRY HARDENING, UPDATE CHECKER CACHE BUST, MERMAID NPM AUDIT FIX (5 CVEs), PRO STATUS PAGE IMPROVEMENTS
>
> **AUGUST 6, 2026 UPDATE (v1.1.46):** COMPREHENSIVE BACKUP & RESTORE (11 EXPORT PROVIDERS), GITHUB-BASED PLUGIN UPDATER (772 LINES), ABILITIES API SELECTIVE ADOPTION (includes/abilities/ FRAMEWORK, 5 CLASSES, 5 TEST FILES), STATUS PAGE FIXES (REST FATAL ERROR, JS, i18n), KNOWLEDGE BASE AUTO-BUILD CI, PHPCS CLEANUP (100+ FILES)
>
> **AUGUST 5, 2026 UPDATE (v1.1.45):** SELF-HOSTED OCR (UNLIMITED-OCR + DEEPSEEK-OCR, 17 FILES, +4,087 LINES), EMBEDDED ADDON v0.2.0 (VOICE, OPENMED, MCP ABILITIES), AI TRANSPARENCY & SGI COMPLIANCE, COMIC READER v0.2.0, GRAPHIFY STANDALONE PLUGINS v1.0.1, BUILD/RELEASE AUTOMATION
>
> **AUGUST 4, 2026 UPDATE (v1.1.44):** CCT STABILITY (4 PRs), API KEY RESOLUTION (2 PRs), PROPOSAL 016 ARCHITECTURE HARDENING (ALL WAVES), PROPOSAL 017 POLLING/QUEUE/LOAD-BALANCING, DEFERRED SECURITY #5755, DOCS (FOR_REVIEWERS v1.1.43, 16 BROKEN LINKS FIXED, GRAPHIFY ECOSYSTEM AUDIT)
>
> **AUGUST 1, 2026 UPDATE (v1.1.43):** MCP 2026-07-28 STATELESS CORE, SECURITY v1.1.43 HARDENING (SSRF/CSRF/SQL/XSS), OKF v0.2 TRUST-SIGNALS, ICP SYSTEM (PRO CRM PHASE G), PRO MODULE REGISTRY PSR-4, HEXAGONAL ARCHITECTURE PURITY, 7 PLAYBOOK/PROFESSION SYNC FIXES, PHASE 3 OPERATIONAL SECURITY, WPCS 3.4.1 (CVE-2026-45293)
>
> **JULY 29, 2026 UPDATE (v1.1.42):** SECURITY INFRASTRUCTURE (7 CLASSES), FRAMEWORK-AGNOSTIC CORE (nvoos/core), STATUS PAGE AND INCIDENT COMMUNICATION (PRO), 21 AGENT SKILLS + 6 BMAD AGENTS, ALGORAVE ADDON, SECURITY HARDENING (12 FIXES)
>
> **JULY 16, 2026 UPDATE (v1.1.40):** PHASE 8 PRO TOOLKIT MCP SERVERS (33 total, +4: Pro Scheduler, FlowHub, Shopify Sync, EZuite). OAUTH 2.0 MCP AUTHENTICATION (PKCE, hierarchical scopes, token management UI). PER-TOOLKIT MCP SETTINGS SLUG FIX. CONTENT FORMAT AWARENESS. RESEARCH→PAPER STORE→DRAFT PIPELINE. SETTINGS CREDENTIAL SPLIT. DEMO VIDEO PIPELINE. KIMI & DEEPSEEK PARITY. JULY 2026 MODEL CATALOG. OOS SCHEMASTORE + 45 TESTS. SSE HTTP/2 FIXES. SETTINGS IMPORT/EXPORT BATCH. CREDENTIAL BATCH FIXES.
>
> **JULY 10, 2026 UPDATE (v1.1.38):** PAGE AGENT ADDON v0.1.0, PRO SPA v2 MAJOR PARITY & POLISH, PER-USER CHAT MEMORY TOGGLE, CREATE_POST/SAVE_POST MARKDOWN-TO-HTML + TAXONOMY SUGGESTIONS, WORKFLOW BLUEPRINT EXISTING-CONTENT AWARENESS, SPA ACCESSIBILITY, ZAP TRIAGE
>
> **JULY 8, 2026 UPDATE (v1.1.37):** JETENGINE META HELPER UNIVERSAL, PLACES ENRICHMENT, RABBITMQ + QUEUE INFRASTRUCTURE, MULTI-TENANT DB ISOLATION PHASE 0-4, DSPARK ADMIN UI, CROCOBLOCK DS ADDON, TEST COVERAGE (329 TOOLS / 28 TOOLKITS), DOCS HUB BROKEN LINK ENGINE, OWASP ZAP DAST, 30+ BUG FIXES
>
> **JULY 4, 2026 UPDATE (v1.1.36):** EZUITE INVENTORY SYNC, RALPH LOOP ORCHESTRATION, JETBOOKING/JETAPPOINTMENT, MOONSHOT/Z.AI PARITY, SYNC LOG MANAGER, TOOL PRESETS AUTO-SELECT, HTTRACK CACHE, 45+ BUG FIXES
>
> **JUNE 29, 2026 UPDATE (v1.1.35):** FLOWHUB INVENTORY SYNC, SHOPIFY SYNC, NECESSITY GATE LAYER J, LOCAL VOICE STT, REMOTE SITE ADMINISTRATOR BLUEPRINT, BULK IMPORT TOOLS, FIXES
> - **FlowHub Inventory Sync Pro Toolkit (PR #5501)** — 6-tool cannabis dispensary management: products, inventory, locations, sync, analytics, alerts. P1 proxy support + P2 CCT auto-registration (PR #5502). Auth, decryption, location_id, null-guard fixes (PRs #5500, #5503, #5507, #5510).
> - **Shopify Sync Pro Toolkit (PR #5502)** — 5-tool bi-directional sync: products, orders, inventory, analytics, settings. Dashboard widget. Tool reference docs.
> - **Necessity Gate Layer J** — irreversibility-weighted safety profiles scoring tool calls by risk before execution. Request context crash fix.
> - **Local Voice Embedded STT (PR #5498)** — three pluggable browser-side STT backends (Web Speech, Whisper.cpp WASM, Vosk WASM). Offline-first.
> - **Remote Site Administrator Blueprint** — 22-tool assistant blueprint for full remote/local WP/WooCommerce site management with JetEngine, JetFormBuilder, and REST API control.
> - **Places & Calendar Bulk Import (PR #5509)** — batch import tools for Places and Calendar Booking toolkits.
> - **CLI site-import** — multi-phase HTML mirror import subcommand for migrating static sites.
> - **Voice Realtime Auto-Detect (PR #5508)** — WebRTC/WebSocket auto-selection, duplicate message fix, VAD improvements.
> - **Remote Connections Fixes (PR #5499)** — WordPress case handling, FlowHub/Printful credential storage, Printful connection type.
> - **Bug Fixes** — token-scoped assistant resolution (PR #5497), user_id empty fallback (PR #5495), credential token mapping (PR #5493), post type name lengths (PR #5484), OpenAI image cleanup (PRs #5489–#5491).
> - **Agent Context Sync** — AGENTS.md, CLAUDE.md, .context/pro-vs-base.md updated for v1.1.35.
> - **Versioning** — bumped to 1.1.35 placeholder.
>
> **JUNE 27, 2026 UPDATE (v1.1.34):** GPT-REALTIME-2 VOICE MODELS, MULTI-CHANNEL RESULT DELIVERY UI, GRAPHIFY ECOSYSTEM, BUG FIXES
> - **GPT-Realtime-2 Voice Models (PR #5479)** - GA Realtime API, WebRTC transport, Translate + Whisper models, 128K context, reasoning effort. wait_for_user tool.
> - **Multi-Channel Result Delivery UI (PR #5465)** - Telegram, Discord, WhatsApp, Google Chat in schedule modal.
> - **Pro Scheduler AI Delivery (PR #5466)** - AI responses routed through scheduler delivery pipeline.
> - **Graphify Ecosystem (PRs #5475-#5480)** - Remote drivers with Bridge class. WP 7.0 Connectors. wp.org compliance.
> - **3 Reasoning-Tool Fatal Bugs Fixed** - success() -> format_chat_response(). Plus trim() on array and count() on null guards.
> - **CRM Pipeline (PRs #5469, #5474, #5473)** - Deal import/Gmail fix. Multi-source auto-import. Upwork/LinkedIn toggle.
> - **Security (PRs #5464, #5463, #5461)** - CVE-2026-55602, Gemini cache, GPT image routing.
> - **Bug Fixes (PRs #5472, #5470, #5468)** - Docs Hub REST/permalink. nv-cloud-init guard. Docs Hub sync.
> - **Documentation** - GPT-Realtime-2 proposal + plan. FastAPI porting plan (PR #5467).
> - **Versioning** - bumped to 1.1.34.
>
> **JULY 16, 2026 UPDATE (v1.1.40):**
> - **WP 7.0 Connectors Credential Integration (PR #5458)** — Credential_Resolver integrated into all 17 AI client get_api_key() methods. Fallback chain: WP 7.0 Connectors → plugin settings → env vars → PHP constants. get_key_source() / get_key_source_label() added. Credential source badges and WP 7.0 Connectors hints rendered in admin settings UI. All 13 provider API key field descriptions updated. Provider diagnostics show key source column. Settings health check counts credentials via resolver. 17 Pro addon files updated to use Credential_Resolver::has_credentials() / get_api_key().
> - **nvoos-graphify v1.0.0 Release (PR #5456)** — Standalone nvoos-graphify plugin released at v1.0.0 (Plugin Check compliant). nvoos-graphify-ai released at v1.0.0-dev. Fixed 8 output-escaping errors, critical prepare() spread-operator bug, vector → embedding_vector column rename (MariaDB/MySQL conflict), snake_case→camelCase method calls across tools/controllers/cross-plugin integrations. Documented REST access model: read + guest token for reads, manage_options for export/write.
> - **Security Dependencies (PR #5457)** — guzzlehttp/guzzle 7.10.0 → 7.12.1 (CVE-2026-55568, CVE-2026-55767). guzzlehttp/psr7 2.11.0 → 2.12.1 (CVE-2026-55766). guzzlehttp/promises 2.3.0 → 2.5.0. undici npm override >=7.28.0 → >=8.5.0.
> - **npm Security (PR #5438)** — 29 npm alerts resolved across 14 packages: undici (CVE-2026-9697, CVE-2026-9678), http-proxy-middleware (CVE-2026-55603), nodemailer (GHSA-p6gq-j5cr-w38f), webpack-dev-server (CVE-2026-9595), dompurify (GHSA-cmwh-pvxp-8882). Fixed critical duplicate overrides key in root package.json.
> - **Bug Fix — WP All Import/Export Pro Tool Paths** — Fixed four require_once paths in the Pro bootstrap missing -pro- in filenames, causing fatal errors when those tools loaded.
> - **Bug Fix — Tool Status Label Loader** — Replaced @file_get_contents() with set_error_handler('__return_true') in both copies of load_tool_status_labels() to prevent leaked warnings from corrupting MCP JSON-RPC responses.
> - **Dependencies** — 15 Dependabot bumps across Composer, npm (stripe, zod, p-queue, csv-parse, react-query, puppeteer, vitest, wrangler, eslint-plugin, workers-types, types/node), and GitHub Actions (codecov 4→7, action-gh-release 2→3).
> - **Housekeeping** — Stale 1.1.31 and 1.1.32 build zips removed (PR #5437). SPA addon ZIPs rebuilt.
> - **Versioning** — bumped to 1.1.33 across all manifests. Tool count: ~195 base + ~795 Pro (~990 total; live registry is authoritative).
>
> **📌 JUNE 19, 2026 UPDATE (v1.1.32):** 📝📬⏱️🔧 **CONTENT FORMAT TEMPLATES, RESULT DELIVERY PIPELINE, FEATURED IMAGE SERVICE, PROVIDER TIMEOUT FIXES, SCHEDULE TRIGGER STABILITY**
> - **Content Format Templates & Featured Image Generation (PR #5433)** — Content Format Template CPT (`mcp_ai_content_format_template`). `WP_MCP_AI_Content_Template_Engine` with Anthropic-optimised AI prompts. `WP_MCP_AI_Featured_Image_Service` with 3-provider fallback (DALL-E/Gemini/Cloudflare) and 5 image styles. Image Generation Provider dropdown on CPT metabox. Provider image settings respected instead of hardcoded `dall-e-3`/`hd`. 5 workflow presets updated with image gen nodes. `resolve_node_template_variables` for cross-node variable passthrough. 5 default templates seeded on activation.
> - **Result Delivery Pipeline (PR #5425)** — `WP_MCP_AI_Result_Delivery_Service` (1,056 lines) routes schedule results to 8 channels (email, Slack, Discord, Telegram, SMS, Paper Store, WordPress post, webhook). Both success and failure paths deliver. Pre-configured for 8 presets.
> - **ECA Document Generation (PR #5423)** — ECA Consolidate & Add page with document generation tools.
> - **Duplicate Posts & Provider Image Fixes (PR #5434)** — WordPress delivery removed from blog presets to prevent duplicates. Systemic guard skips WordPress delivery when AI tool calls include `create_post`/`save_post`.
> - **6 Provider Clients Timeout Fix (PR #5431)** — DeepSeek, Baseten, DigitalOcean, OpenRouter, Kimi, Cloudflare now respect global `request_timeout` setting instead of hardcoding 60s.
> - **Schedule Trigger Stability (PRs #5429, #5430)** — Trigger crash fixed. Save persistence restored for delivery channels and display fields.
> - **Paper Store Delete Fix (PR #5432)** — Hidden POST inputs added to delete confirmation form.
> - **ECA Settings & Attachment Fix (PR #5421)** — Menu placement and upload crash resolved.
> - **npm CI & Jest Resilience (PR #5428)** — Babel ESM override for Node 18/20. Jest graceful fallback. npm ci lockfile sync for 5 addons.
> - **Dependencies** — 14 safe Dependabot bumps. 8 npm audit CVEs. phpspreadsheet 5.7.0→5.8.0.
> - **Versioning** — bumped to 1.1.32 across all manifests. Tool count: ~195 base + ~795 Pro (~990 total; live registry is authoritative).
>
> **📌 JUNE 12, 2026 UPDATE (v1.1.29):** ⚡🧠🥧🛡️ **PRO TOOLKIT OPTIMIZATIONS, CHAT TRANSCRIPT & MEMORY RETENTION, DIETPI PRO TOOLKIT, LAYER I GUARDRAILS, CONTEXT WINDOW MANAGEMENT, LIBRECHAT, SCHEDULE ANYTHING SAAS, VECTOR SEARCH, CRM ENHANCEMENTS**
> - **Pro Toolkit Optimizations Phase 1–3** — Autoload control, query caching, and lazy loading across 6 Pro toolkits (Chat Channels, Social Media, Healthcare, Ecommerce, Calendar/Orchestration, Document Generation). Full doc: [`docs/features/pro-toolkit-optimization.md`](features/pro-toolkit-optimization.md).
> - **Chat Transcript & Memory Retention** — `WP_MCP_AI_Transcript_Retention` (Base, 437 lines) and `WP_MCP_AI_Memory_Retention` (Pro, 358 lines) with configurable TTL-based cleanup. Full doc: [`docs/features/chat-transcript-retention.md`](features/chat-transcript-retention.md).
> - **DietPi Pro Toolkit Phases 0–3** — 19+ tools for DietPi server management (system info, backup, provisioning, SSH proxy). MCP server integration. Full doc: [`docs/features/dietpi-pro-toolkit.md`](features/dietpi-pro-toolkit.md).
> - **Layer I Guardrails — Jailbreak Prevention** — Pre-provider jailbreak detection and capability boundary enforcement. Full doc: [`docs/features/layer-i-guardrails.md`](features/layer-i-guardrails.md).
> - **Context Window Management** — Pre-flight validation across all 13 providers via shared `validate_context_window()` helper with tiktoken integration, estimator metabox, and token-budget tool capping. Full doc: [`docs/features/context-window-management.md`](features/context-window-management.md).
> - **LibreChat Addon** — Code interpreter, speech services, and web search reranker.
> - **Schedule Anything SaaS Platform** — Full SaaS booking platform with Stripe integration.
> - **Vector Search Enhancements** — HNSW index, content/context embedding stores, hybrid semantic search.
> - **CRM Enhancements** — Email import with scheduled polling, lead pruning, inline tag editing, email priority/exclude actions.
> - **OAuth/API Disconnect Buttons** — One-click disconnect with automatic token clearing.
> - **Bug Fixes** — 25+ fixes: CPT slug length limits, agentic loop tool persistence, slider/range rendering, well-known endpoints, tool-status guard, docs hub rebuild stalls, chat addon endpoints, provider validation, playbook orphans, and more.
> - **Security** — guzzlehttp/psr7 CVE-2026-49214, shell-quote CVE-2026-9277, dependabot alerts #211–#213.
> - **Versioning** — bumped to 1.1.29 across all manifests. Tool count: ~195 base + ~795 Pro (~990 total; live registry is authoritative).
> - **Real-Time SSE Streaming** — Enabled for OpenAI, DeepSeek, and all OpenAI-compatible providers. "Disable Native Streaming" toggle in Advanced → System tab. `wp_mcp_ai_disable_native_streaming` filter.
> - **35 New OOS Core Tools** — Data tools (GetPostTaxonomies, CountPosts, GetPostMeta, TruncateText, MergeArrays), format tools (FormatDate, TimeAgo, ParseCsv, MathEval, ColorConvert), infrastructure (EventDispatcher, Queue), cache tools, and OOS/core test infrastructure.
> - **Extended Cognition Vision Recognition** — Visual product/brand recognition. Camera viewfinder UI with detection overlays, consent gate.
> - **Graphify Tools Capability Fence** — Missing `WP_MCP_AI_Tool_Default_Capability` trait and `get_required_capability()` added to all Graphify tools.
> - **JetFormBuilder Submission Tools — 8 Fixes** — Empty results for non-admin users, form discovery pipeline, PHPCS warnings, REST route matching, form-type auto-detection, plugin detection. Integration reference docs added.
> - **DeepSeek Agentic Tool Handling** — Tool message filtering and payload normalisation for agentic workflows.
> - **Documentation Link Fixes** — Broken links after Unix-theory reorganization resolved.
> - **June 2026 Model Pricing** — All 13 provider pricing updated.
> - **Plugin Restructuring Proposals v3.0** — Graphify-centric architecture spec and roadmap.
> - **Versioning** — bumped to 1.1.27 across all manifests.
>
> **📌 MAY 31, 2026 UPDATE (v1.1.25):** 🧩☁️🏢💬📂 **UNIFIED BLUEPRINT SYSTEM, CLOUDWAYS TOOLKIT, CRM TOOLKIT (PHASES A–E), CHAT UI ENHANCEMENTS, UNIX-THEORY REORG PHASE 4–5**
> - **Unified Blueprint System** — 55 pre-built AI assistants across 25 toolkits with one-click import. Shared `WP_MCP_AI_Blueprint_Installer`. JSON Schema validation. Healthcare blueprint import tool with HIPAA-aware templates. 4 Aerlinn blueprints. Full doc: [`docs/features/unified-blueprint-system.md`](features/unified-blueprint-system.md).
> - **Cloudways Pro Toolkit** — 60 AI tools for server/app management via Cloudways API v2. `WP_MCP_AI_Cloudways_Client` OAuth singleton. Tool categories: Server Mgmt, App Mgmt, Security, Backups, Team, DNS. Admin dashboard with real-time status. Full doc: [`docs/features/cloudways-toolkit.md`](features/cloudways-toolkit.md).
> - **CRM Toolkit Phases A–E Complete** — 70+ tools: Lead Management (A), Multi-channel Triage (B), Integration Hooks (C), Extensibility Hooks (D), Compliance (E). Command Center, per-CPT research pages, analytics dashboard, REST API at `/mcp-ai-pro/v1/crm/`. Full doc: [`docs/features/crm-toolkit.md`](features/crm-toolkit.md).
> - **Chat UI Enhancements** — 7 features: profile card, stop generation, feedback widget, code copy, dark mode, saved prompts, prompt search. Base + Pro support. Full doc: [`docs/features/chat-ui-enhancements.md`](features/chat-ui-enhancements.md).
> - **Unix-Theory Reorg Phase 4–5** — Pro tools reorganised into modular Unix-theory folders. Stale `require_once` paths + hardcoded paths fixed.
> - **Pro Toolkit MCP Server Settings** — Phases A–C admin page.
> - **Build Infrastructure** — `workflow_dispatch` commits, `build/.gitkeep` restored, WSL auto-detection.
> - **Versioning** — bumped to 1.1.25 across all manifests. Tool count: ~195 base + ~765 Pro (~960 total; live registry is authoritative).

> **📌 MAY 21, 2026 UPDATE (v1.1.21):** 🛡️🔒🧠⚡ **WP.ORG COMPLIANCE COMPLETE, CANONICAL RETURN ENVELOPE, SEMANTIC COMPRESSION, AI PROMPT CACHING, MEMORY LAYER PHASES 3–7**
> - **WordPress.org Compliance — All 10 Findings (F1–F10) Resolved.** 53 files converted from inline scripts/styles to WP enqueue APIs; 11 PHP parse errors fixed. Re-audit verified: zero dangerous functions, all superglobals sanitized, all HTTP calls timed out, zero bare phpcs:ignore. Full evidence: [`docs/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_19.md`](operations/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_19.md).
> - **Canonical Return Envelope — Unix Theory P0/P1 Complete.** 191 non-canonical returns → `WP_Error` across 105 files. `WPMCPAI.Tools.CanonicalReturnEnvelope` + `SanitizeAtEntry` sniffs clean.
> - **Semantic Caveman Compression** — `WP_MCP_AI_Semantic_Compressor` (1,988+ lines + 1,156 test lines). Opt-in prompt token optimization. Settings in Orchestration tab.
> - **AI Prompt Caching** — `WP_MCP_AI_Chat_Response_Cache` + `WP_MCP_AI_Prompt_Optimizer` across all 5 providers. Cache Performance dashboard.
> - **Memory Layer 2026 Phases 3–7** — Auto-capture (P3), RRF fusion (P4), confidence decay (P5), provenance tracer (P6), Memory Health + Retrieval Waterfall + Session Replay (P7). CCT migrator disabled by default.
> - **Model Catalog May 2026** — DeepSeek V4, Gemini consolidation, pricing refresh.
> - **@wordpress/env** dev dependency.
> - **Domain migration** — nvoos.com → nvoos.pro / nvoos.cloud.
> - **Versioning** — bumped to 1.1.21 across all manifests.

> **📌 MAY 18, 2026 UPDATE (v1.1.20):** 🧠🎛️ **MEMORY LAYER 2026 PHASE 7 UI/UX COMPLETE**
> - **Phase 7a — Memory Health subtab** — Orchestration Memory Health view with live status, threshold policy, and chat-memory availability.
> - **Phase 7b — Retrieval Waterfall panel** — Memory Drawer retrieval-path visibility (RRF + legacy breakdown + path metadata).
> - **Phase 7c — Session Replay tab + route** — `GET /mcp-ai/v1/chat-memory/sessions/{session_id}` endpoint + drawer integration.
> - **Coverage** — REST + JS tests for session replay route, service, and drawer behavior.
> - **Versioning** — bumped to 1.1.20 across all manifests.

> **📌 SEPTEMBER 8, 2026 DOCUMENTATION REFRESH (v1.1.72):** `docs/getting-started/USE_CASES_AND_QUICKSTARTS.md` refreshed to independent doc revision 3.0 with `docs/getting-started/_USE_CASES_FACT_SHEET.md` (Rev 3.0) as the companion source for point-in-time counts. Current public framing: ~1,568 tools (~303 base + ~1,265 Pro), ~190 profession templates, 10 GA SPA-manifested Pro toolkits, 31 Pro toolkits, 33 toolkit MCP servers, 74 base + 41 Pro bundled skills, 15 shipping providers, and model catalog `2026.09.05` (228 models); the live registry remains authoritative. New coverage: Google Workspace, Vision Analysis, Workflow Builder + Pro Schedule Manager, Deep Research, Pro SPA v2, Content Graph ecosystem, Chat SPA 0.7.0 (Phase 8), Docs Hub 0.4.3.

> **📌 MAY 17, 2026 DOCUMENTATION REFRESH:** `docs/getting-started/USE_CASES_AND_QUICKSTARTS.md` was refreshed to independent doc revision 2.0 and now cites `docs/getting-started/_USE_CASES_FACT_SHEET.md` as the companion source for point-in-time counts. Current public framing is ~830 tools (~195 base + ~635 Pro), ~190 profession templates, 10 GA SPA-manifested Pro toolkits, and model catalog `2026.05.04`; the live registry remains authoritative.

> **📌 MAY 18, 2026 UPDATE (v1.1.19):** 📡🔒🧩💬 **KIMI PROVIDER, ACP SERVER, MCP BRIDGE, P7 FOLDER READMES, SECURITY HARDENING, CHAT BUBBLE SWEEP**
> - **Kimi (Moonshot AI) provider** — 10th first-class language-model provider. `WP_MCP_AI_Kimi_Client` at `https://api.moonshot.cn/v1`. Models: kimi-k2.6 (256K, default), kimi-k2-thinking (CoT), moonshot-v1-*. Settings → Providers → Kimi subtab.
> - **ACP Server** — Full Agent Client Protocol implementation. `WP_MCP_AI_ACP_Server` + `WP_MCP_AI_ACP_JSONRPC_Dispatcher` + `WP_MCP_AI_ACP_Session_Manager` + `WP_MCP_AI_ACP_Session_Bridge` + `WP_MCP_AI_ACP_Transport_HTTP`. JSON-RPC 2.0 over HTTP/SSE. `/.well-known/ai-peer` extended. `enable_acp_server` + `acp_require_approval` toggles in Orchestration → Settings. PHPUnit coverage in `tests/acp/`. Reference: [`docs/features/acp-server.md`](features/acp-server.md).
> - **MCP Bridge** — `bin/mcp-bridge.js` stdio-to-HTTP relay for Claude Desktop, Cursor, Zed.
> - **Unix Theory P7** — Folder README convention complete. Every `includes/` subdir ships a `README.md`. Enforced by `composer run docs:check-folder-readmes`. Convention: [`docs/guides/developer/folder-readme-convention.md`](developer/folder-readme-convention.md).
> - **GDPR** — JetEngine privacy exporters for CCT data (transcripts, memory, approvals).
> - **Security hardening** — Settings-key encryption + admin-UI masking; webhook secret enforcement; SSRF via `wp_safe_remote_get`; attachment URL scheme allowlist; client-log debug-gate.
> - **Chat Bubble sweep (13 PRs)** — Self-init via `wpMcpAiChatInit`; `kses_chat_output()` preserves form controls; Test Model fully restored; panel-fit + scoped CSS.
> - **Docs** — `USE_CASES_AND_QUICKSTARTS.md` Rev 2.0; `_USE_CASES_FACT_SHEET.md` as source of truth.
> - **Versioning** — bumped to 1.1.19 across `mcp-ai-wpoos.php`, `constants.php`, `package.json`, `package-lock.json`, `readme.txt`, `CHANGELOG.md`, `README.md`.

> **📌 MAY 14, 2026 UPDATE (v1.1.18):** 🧠⚙️📡🛡️ **UNIX THEORY P0–P6, DIGITALOCEAN PROVIDER, ASYNC CHAT CONTINUATION, JOBS/TASKS DRAWER, TOOLKIT MCP SERVERS PHASE 7**
> - **Unix Theory Compliance Phases P0–P6** — canonical return envelope + `WPMCPAI.Tools.CanonicalReturnEnvelope` PHPCS sniff (P0/P1); capability-fence audit (P2); `WP_MCP_AI_Tool_Data_Contract_Interface` (P3); tool-lifecycle descriptor 5th arg + OTel `nvoos.tool.data_type` / `duration_ms` (P4); back-compat alias infrastructure on the tool registry (P5); `WPMCPAI.Tools.SanitizeAtEntry` PHPCS sniff (P6). Master proposal: [`docs/proposals/UNIX_THEORY_COMPLIANCE_ENHANCEMENT_PROPOSAL.md`](project/proposals/UNIX_THEORY_COMPLIANCE_ENHANCEMENT_PROPOSAL.md). Codification doc: [`docs/proposals/audits/P6-sanitize-escape-codification-2026-05.md`](project/proposals/audits/P6-sanitize-escape-codification-2026-05.md).
> - **DigitalOcean Serverless Inference provider** (9th provider) — `WP_MCP_AI_DigitalOcean_Client` + OpenAI-compatible chat / tool calls / streaming / embeddings; default embedding model `gte-large-en-v1.5`; Provider Diagnostics card. Reference: [`docs/features/ai-providers/digitalocean.md`](features/ai-providers/digitalocean.md).
> - **Async chat continuation** (slices 1–6) — durable store, dispatcher, LLM re-entry, SSE frame buffer, Pro webhook notifier, OTel hooks + Jest tests. Plan: [`docs/features/chat/async-continuation.md`](features/chat/async-continuation.md).
> - **Jobs/Tasks Drawer + cron-status** (PRs A–G) — inline job-progress card subscribing to `wpMcpAiJobBus`; `POST /mcp-ai/v1/cron-status/{job_id}/cancel|retry` routes; Tasks Drawer + toasts (default-on via `wp_mcp_ai_chat_tasks_drawer` filter); 5 OTel hooks → `nvoos.chat.jobs.*` spans. Docs: [`docs/features/chat/cron-status-integration.md`](features/chat/cron-status-integration.md), [`docs/guides/developer/tool-development/registering-a-job-source.md`](developer/tool-development/registering-a-job-source.md).
> - **Toolkit MCP Servers Phase 7 admin UI** — `WP_MCP_AI_Pro_Toolkit_MCP_Servers_Page` (slug `nvoos-pro-toolkit-mcp-servers`) — 5-tab admin page (Servers / Detail / Audit / Discovery / Help).
> - **JetEngine CCT memory mirror** — `retrieve_agent_memory` + `recall` hydrate from the CCT mirror when available.
> - **Security / maintenance** — langsmith `>=0.6.0` (GHSA-3644-q5cj-c5c7); `wp_read_video_metadata` guard in Veo/Sora tools; production autoload restoration.
> - **Agent surfaces refreshed** — `.bmad/`, `.codex/`, `.context/`, `.devcontainer/`, `.github/agents/`, `.vscode/`, `.zed/` all reviewed and brought in lockstep. `toolkit-spa-maintainer` now mirrored from `examples/agents/` into both `.github/agents/` and `.zed/settings.json` (13 profiles).
> - **UI/UX Pro Max Skill Bundle** — New bundled Agent Skill `ui-ux-pro-max` with comprehensive UI/UX Design Pack. Includes 25+ CSV data files covering color palettes, typography scales (including Google Fonts), icon libraries, UI components, design patterns, and stack-specific guidelines for React, Vue, Angular, Laravel, Astro, Svelte, Flutter, SwiftUI, Jetpack Compose, and more. Python utility scripts for design system search and core operations. New `ui-ux-design` skill pack. See `includes/bundled-skills/ui-ux-pro-max/`.
> - **Versioning** — bumped to 1.1.18 across `mcp-ai-wpoos.php`, `constants.php`, `package.json`, `package-lock.json`, `readme.txt`, `CHANGELOG.md`, `README.md`.

> **📌 MAY 10, 2026 UPDATE (v1.1.17):** 🛡️💬📚🧪 **WP.ORG COMPLIANCE, CHAT SPA PHASES 1–7, DOCS HUB v0.3.8, TOOLKIT SPA PHASES 5–12, COVERAGE CAMPAIGN**
> - **WP.org Compliance Hardening** (PRs #4892, #4902) — B1/B2/B3/B5/B8/B10/B11/B12/B13 reviewer findings resolved. `WP_MCP_AI_User_Context_Helper` centralises privileged-op hardening. Full evidence: [`docs/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_09.md`](operations/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_09.md). Reviewer response table: [`SUBMISSION.md`](../SUBMISSION.md).
> - **Build-pipeline split** — `--wp-org` flag in `bin/build-plugin-zip.sh` produces a WP.org-submission ZIP; full GitHub Release ZIP built separately. `addons/` + `.zed` + root `*.md` excluded from the WP.org artifact.
> - **Chat SPA addon** (`addons/chat-spa/`) — all 7 phases complete (v0.6.0): SSE adapter, tool-call cards, transcripts sidebar, memory drawer, HITL approval bar, file attachments + regenerate, `WP_MCP_AI_LEGACY_CHAT_JS` opt-out constant.
> - **Docs Hub addon** (`addons/docs-hub/`) — evolved from v0.1.0 to v0.4.1: remote-first defaults, tree-picker UX, chunked rebuild + CLI, a11y hardening, syntax highlighting (rehype-highlight), `NV_oOS_Docs_Hub_Sitemap_Provider`, PageFooter, SSRF hardening, plugin-update rebuild trigger (`wp_mcp_ai_plugin_updated`), version-mismatch rebuild guard, slug-map link resolution + case-insensitive suggestions.
> - **Toolkit SPA Blueprint Phases 5–12** — a11y, i18n, PHPUnit tests, bundle-size CI, scaffolder auto-patch, 10 Tier-A manifests complete; canvas-toolkit v0.2.0 (whiteboard/bpmn/mermaid), document-editor v0.2.0 (GrapesJS), media-studio Phase 4.
> - **PHPUnit + Vitest coverage campaign** (PRs #1–#11) — 271 AJAX handlers covered; PHPUnit baseline + non-regression CI gate; Vitest scaffolding for all 6 SPA addons.
> - **Dependabot security sweep** — 33 alerts resolved across all npm manifests.
> - **Versioning** — bumped to 1.1.17 across `mcp-ai-wpoos.php`, `constants.php`, `package.json`, `package-lock.json`, `readme.txt`, `CHANGELOG.md`, `README.md`.

> **📌 MAY 6, 2026 UPDATE (v1.1.16):** 🛠️ **SAAS CONTROLLER ADDON (v0.1.0) + STRUCTURED LOGGING INTEGRATION**
> - **SaaS Controller Addon** (`addons/saas-controller/`, v0.1.0) — operator-side WordPress admin toolkit for provisioning and managing the NV oOS Cloud control plane. All 11 phases shipped. New reference doc: [`docs/saas-controller.md`](operations/deployment/saas-controller.md).
> - **Structured Logging Integration** (PR #4849) — `WP_MCP_AI_Logger` integrated across `WP_MCP_AI_Agent_Memory_CCT_Bridge`, `WP_MCP_AI_Transcript_Mining_Job`, Algorave, Canvas, Webchat, Fantasy Football, Graphify, SaaS Controller addons, and core admin/service components. New test classes: `test-agent-memory-cct-bridge-logging.php`, `test-transcript-mining-job-logging.php`.
> - **Versioning** — bumped to 1.1.16 across `mcp-ai-wpoos.php`, `constants.php`, `package.json`, `package-lock.json`, `readme.txt`, `CHANGELOG.md`, `README.md`.

> **📌 MAY 5, 2026 UPDATE (v1.1.15):** 🔌 **NEW PROVIDERS (OPENROUTER + DEEPSEEK), ORCHESTRATION PHASES 1–7, LLM HARNESSING GA, OBSERVABILITY UI, GRAPHIFY DATA-SOURCE BRIDGE**
> - **New AI providers** — OpenRouter (`WP_MCP_AI_OpenRouter_Client`), DeepSeek (`WP_MCP_AI_DeepSeek_Client`), Kimi K2.6, Qwen 3.6 added. LM Studio gains native cURL SSE streaming.
> - **Orchestration Phases 1–7 re-landed** — HITL approval queue, prompt-injection guardrail (Layer I), structured output, OTel span exporter, DAG builder, durable runs, triggers/webhooks, sub-agents, Pro vector-store adapter, Pro team budget manager. All JetEngine CCT bootstraps now on `init` priority 11+.
> - **Observability UI** — Observability dashboard under **Orchestration** tab; OTLP endpoint + token configurable in **Tools → Connections**.
> - **LLM Harnessing Subsystem (Layers A–H)** ships GA — seven opt-in epistemic layers. Reference: [`docs/llm-harness.md`](features/llm-harness.md).
> - **Chat-client Memory Bridge G-series** — complete with site-wide admin toggle in **Orchestration → Settings**.
> - **Retroactive Transcript Mining** — three stuck-job root causes fixed (PRs #4804 #4826). Troubleshooting guide added to [`docs/features/memory/transcript-mining.md`](features/memory/transcript-mining.md).
> - **Graphify NV oOS data-source bridge** — private CPTs, CCT resolvers, MemPalace edges, external `$wpdb` tables. New **Sources (CPT / CCT)** tab on Knowledge Graph settings page.
> - **Stability sweep** — workflow-not-found, JetEngine CCT prefix, credential nonces, multi-agent dashboard TypeError, site-health polyfill, README TOC anchors.
> - **Versioning** — bumped to 1.1.15 across `mcp-ai-wpoos.php`, `constants.php`, `package.json`, `package-lock.json`, `readme.txt`, `CHANGELOG.md`, `README.md`, `docs/QUICK_REFERENCE.md`, `docs/orchestration-reference.md`.
> - **April 2026 Security Audit Summary** (v1.1.10) — New [`docs/compliance/SECURITY_AUDIT_2026_04.md`](operations/compliance/SECURITY_AUDIT_2026_04.md) publishes the consolidated summary of the nine audit deliverables under [`docs/audit/2026-04/`](project/audits/2026-04/). Headline verdict: no Critical findings; 5 High (3 Fixed, 2 Partially Fixed); 14 Medium (all Fixed); 21 Low (14 closed); 10 Informational. Standards: WP Plugin Handbook, WP.org Plugin Directory Guidelines, OWASP Top 10 / API Top 10, WPCS 3.3, PHPCompatibilityWP, GDPR/CCPA, MCP/SSE.
> - **Production-Ready Vendor Autoload** (v1.1.10) — `vendor/` regenerated with `composer install --no-dev --classmap-authoritative`; plugin is deployable from a clean clone (PR #4733).
> - **Veo 3.1 `generate_veo_video` Fix** (v1.1.10) — `seed` parameter now sent only to Veo 2.0; Veo 3.1 rejects it (PR #4735).
> - **README.md / CHANGELOG.md / readme.txt / QUICK_REFERENCE.md** — Updated to v1.1.10.

> **📌 APRIL 25, 2026 UPDATE:** 📊 **MEASUREMENT SUBSYSTEM GA, PHPUNIT 11 UPGRADE (CVE FIX), CHART.JS HANDLE NORMALIZATION, GRAPHIFY RESTORE**
> - **Measurement Subsystem GA** (v1.1.9) — 12 sequenced PRs delivered the full measurement / evals / reward stack: stock metrics (tool-execution, chat-loop, agentic-loop, SSE), persistent metric event store with `wp_mcp_ai_metric_retention_days` filter, eval harness with verifier-independence enforcement, Pro rubric presets + counterfactual runner, OTel JSON exporter, budget envelopes, Measurement dashboard under **Tools → Measurement**, and `wp mcp-ai measurement run|alert-check|list-runs` WP-CLI runner with regression-aware exit codes. New stock metrics `eval.suite.pass_rate` (gauge) and `eval.suite.regression.count` (counter).
> - **PHPUnit 11 Upgrade** 🔒 (v1.1.9) — PHPUnit upgraded to 11.x with WordPress-compat patches to resolve argument-injection CVE **GHSA-qrr6-mg7r-m243**. CI PHP bumped 8.1 → 8.2. `@dataProvider` docblocks migrated to attributes.
> - **Chart.js Handle Normalization** (v1.1.9) — All admin dashboards (ECA, Schedule Manager, Agent Command Center, Measurement) now enqueue a single `wp-mcp-ai-chartjs` handle.
> - **Graphify Knowledge Graph Addon v0.5.0** (v1.1.9) — Optional WordPress Knowledge Graph addon restored under `addons/graphify/`.
> - **New Doc**: [`docs/ORCHESTRATION_REFERENCE.md`](reference/orchestration/ORCHESTRATION_REFERENCE.md) and full [`docs/measurement/`](measurement/) reference set (README, rollout-plan, goodhart-checklist, verifier/reward authoring, eval-harness, persistent-store, dashboard, SSE/stream, tool-execution, chat-turn, budgets, OTel exporter, privacy-matrix, conventions).
> - **README.md / CHANGELOG.md / readme.txt / QUICK_REFERENCE.md** — Updated to v1.1.9 with a new Latest Updates section.

> **📌 APRIL 16, 2026 UPDATE:** 🧠 **PSO ADAPTIVE OPTIMIZATION & ORCHESTRATION REFERENCE**
> - **PSO Optimizer Service** (v1.2.0) — Particle Swarm Optimization for adaptive AI parameter tuning. 7-dimension search space, inertia decay, per-assistant particle state, global swarm convergence. New `pso_adaptive` workflow preset.
> - **Comprehensive Orchestration Reference** (NEW) — [`docs/ORCHESTRATION_REFERENCE.md`](reference/orchestration/ORCHESTRATION_REFERENCE.md) — Single authoritative reference for the entire orchestration layer: all 10 workflow presets, all 13 resource presets (with full settings comparison matrices), PSO algorithm documentation, tool execution orchestrator, load balancer, reasoning controller, multi-agent system, health monitoring, budget enforcement, hooks/filters, data storage keys, admin UI, and service file index.

> **📌 APRIL 15, 2026 UPDATE:** 📋 **ERLANG C TOOLS & FULL TOOL-REFERENCE AUDIT**
> - **Erlang C Queuing Theory Tools** (v1.1.8) — 4 new workforce-management tools: `calculate_erlang_c`, `erlang_c_concurrency_advisor`, `erlang_c_staffing_advisor`, `erlang_c_queue_health`. New `wp_mcp_ai_queue_alert` action hook for SLA breach notifications.
> - **New Feature Doc**: [features/erlang-c-staffing-tools.md](features/erlang-c-staffing-tools.md)
> - **tool-reference.md fully audited** — historical April audit; headline counts are now superseded by the May 17 Rev 2.0 fact sheet (~830 tools, live registry authoritative). Added 14 new sections: OpenAI file/model management, embeddings & vector stores, multi-agent orchestration, agent memory management, reasoning & code analysis, deep research, browser-native AI, Yahoo Fantasy Football toolkit, Newsletter integration, WP All Import/Export, Flowhub, PayHere, and Erlang C tools.
> - **hooks-reference.md** — Added `wp_mcp_ai_queue_alert` action with full parameter schema and usage examples.
> - **QUICK_REFERENCE.md** — Updated to v1.1.8 with new Recent Updates section.

> **📌 APRIL 8, 2026 UPDATE:** 📐 **ARCHITECTURE REFRESH & REQUEST FLOW WALKTHROUGH**
> - **Architecture Overview Refreshed** – Updated from Dec 2025 (3 providers, 133 tools) to current state: **9 providers**, **837 tool classes** (227 base + 610 pro), **34 REST controllers** (16 base + 18 pro), **64 service classes**, accurate directory structure with file counts, v1.1.6 version history entry.
- **Request Flow Walkthrough** (NEW) – End-to-end trace of a chat message through every layer: `sendChat()` → `POST /chat-client` → Authentication (5 methods) → Assistant resolution → SSE setup → Language Model Router (9 providers) → Agentic loop (up to 15 iterations) → Token budget validation (auto-model switch) → SSE events → Frontend render. Covers provider routing table, agentic loop mechanics, tool execution internals, SSE event types, key source file reference, and hooks in the request path.
> - **README.md** – Architecture section updated with current statistics; documentation section fixed stale tool/doc counts, added walkthrough link.
> - **See**: [ARCHITECTURE.md](developer/architecture/ARCHITECTURE.md), [REQUEST-FLOW-WALKTHROUGH.md](developer/architecture/REQUEST-FLOW-WALKTHROUGH.md), [ACP_INTEGRATION.md](project/ACP_INTEGRATION.md)

> **📌 APRIL 2–6, 2026 UPDATE:** 🤝 **A2A PROTOCOL, JETENGINE MCP, AGENT COMMAND CENTER, CHAT BUBBLE, IMAGE VALIDATION**
> - **JetEngine 3.8 MCP Server Integration** (PR #4608) – JSON-RPC 2.0 client bridging into JetEngine's native MCP Server. 7 new Pro tools: `jetengine_mcp`, `jetengine_create_post_type`, `jetengine_create_taxonomy`, `jetengine_create_meta_field`, `jetengine_manage_relations`, `jetengine_site_context`, `jetengine_prompts`. MCP-first dispatch with REST v2 fallback.
> - **Agent-to-Agent (A2A) Protocol** (PR #4578) – Full A2A implementation: `/.well-known/agent.json` discovery, JSON-RPC 2.0 server with task state machine, A2A client, `delegate_to_a2a_agent` tool, push notification webhooks. 60+ tests.
> - **Agent Command Center** (PR #4575) – 7-tab Pro dashboard: Overview, Activity Log, Active Tasks, Approvals, Analytics (Chart.js), Uptime & Health, Strategy. Real per-agent metrics (PR #4593).
> - **Floating Chat Bubble Widget** (PR #4566) – Elementor widget + Gutenberg block. 4 positions, 3 sizes, dark mode, WCAG focus states, `window.wpMcpAiChatBubble` API.
> - **Anthropic & Gemini Subscription Tiers** (PR #4567) – Centralized headers/endpoints, custom base URLs, API key type selectors (standard/team/enterprise). Filter hooks for header injection.
> - **ECA Pro Toolkit — 24 New Tools** (PR #4568) – Attendance, waitlist, scheduling, notifications, analytics, integration, workflow tools. 4 existing tools upgraded.
> - **Image Validation Tools** (PR #4585) – `validate_image_for_product` (9 product types) and `validate_image_for_vehicle` (cleaning/repair). AI Vision–powered, industry-standard A–F ratings.
> - **Agent Workflow Presets** (PR #4580) – 5 new presets: supervisor, pipeline, swarm, hierarchical, review QA. Chat UI sub-agent panel with agent cards and workflow tracker.
> - **Enterprise TMA Templates** (PR #4586) – 5 inline templates upgraded to 5-tab architecture (E-Commerce, CRM, Analytics, Booking, AI Chat).
> - **Shopify Shop TMA** (PR #4602) – New React SPA with catalog, cart, checkout, orders, and AI chat. Critical fixes to Shopify Jewelry TMA.
> - **Per-Connection TMA URLs** (PR #4588) – Multi-bot Telegram support via `/telegram-mini-app/{connection_id}`.
> - **Security** – SQL hardening (PR #4574), guest token TTL fix, output escaping, lodash vulnerability patch (PR #4564).
> - **Bug Fixes** – `execute()` signatures (PR #4609), analytics hooks (PR #4593), TMA auth/imports/white screen (PRs #4590-#4607), model pricing (PR #4565).
> - **Tool Count** – 166 base + 402 pro = **568 total tools** (was 533).
> - **See**: [README.md Latest Updates](../README.md#-latest-updates-marchapril-2026), [CHANGELOG.md](../CHANGELOG.md)

> **📌 MARCH 29–31, 2026 UPDATE:** 🚗 **VEHICLE ESTIMATION TOOLS, SHOPIFY AUTO-RESOLVE, QUICKBOOKS DESKTOP, IMAGE DOWNLOADS, WEBHOOK STATUS**
> - **Vehicle Estimation Tools** – 3 always-available Pro tools (`vin_decode`, `vehicle_repair_estimate`, `vehicle_cleaning_estimate`). VIN decode via NHTSA vPIC, image-to-repair-estimate pipeline, car wash package pricing engine.
> - **Shopify Connection Auto-Resolve** – All 5 Shopify tools auto-resolve `connection_id` from assistant context. New `remote_shopify_connection` tool. `WP_MCP_AI_Shopify_Connection_Resolver` trait.
> - **Webhook Status Admin Page** – Centralized webhook monitoring for 9 connection types under NV oOS Pro Dashboard. Live Telegram checks, set/remove webhook actions.
> - **QuickBooks Desktop Sync** – New `quickbooks_desktop_sync` Pro tool via QODBC relay API. New `quickbooks_desktop` remote connection type.
> - **Listing Image Download Tools** – 3 new Pro tools: `download_google_maps_images`, `download_facebook_page_images`, `download_instagram_page_images`.
> - **Transformers.js v3.8.1** – CDN upgraded from `@xenova/transformers@2.17.2` to `@huggingface/transformers@3.8.1`. WebGPU acceleration, 4 Qwen3 models.
> - **15 Schedule Presets** – CRM Email Correspondence (5), Document Management (5), Upwork Freelancer (5). Total: 100 → 115.
> - **Medical Vitals Dashboard** – Recent reading card, configurable trend range (7D/14D/30D/90D).
> - **Registration Product Research Page** – Quick Import, Guided Entry tabs, product selector sidebar, 3 AJAX handlers.
> - **Copyright Attribution** – `@author`/`@copyright`/`@license` tags across 2,535 PHP + 159 JS/CSS files.
> - **Bug Fixes** – Telegram webhook 403, chat inbox bot names, message pagination, connection_id scoping, workflow presets.
> - **Security** – brace-expansion (CVE-2026-33750) and serialize-javascript (CVE-2026-34043) patched.
> - **Tool Count** – Approximately 800+ tools (≈220 base + ≈580 pro). Counts are approximate and evolve with each release; `WP_MCP_AI_Tool_Registry::get_tools()` is the authoritative source.
> - **See**: [README.md Latest Updates](../README.md#-latest-updates-marchapril-2026), [CHANGELOG.md](../CHANGELOG.md)

> **📌 MARCH 28, 2026 UPDATE:** 🚀 **ONBOARDING WIZARD ENHANCEMENT — PRESET ASSISTANT SEEDING & ACCESSIBILITY**
> - **8 Use-Case Presets** – Content Creator (12 tools), Customer Support (8 tools), E-commerce (11 tools), SEO & Research (12 tools), Developer Copilot (12 tools), Media & Creative Studio (11 tools), Site Administrator (13 tools), General Purpose (12 tools)
> - **Assistant Seeding** – Selecting a preset creates a fully-configured `mcp_ai_assistant` CPT post with tools, system prompt, provider, model, and temperature. First assistant auto-set as default.
> - **WCAG 2.1 Accessibility** – WAI-ARIA tablist/tab/tabpanel for provider tabs, keyboard navigation, `aria-current="step"` progress, `aria-live="polite"` feedback, `focus-visible` outlines
> - **External JavaScript** – Inline scripts extracted to `assets/js/onboarding-wizard.js` with `wp_localize_script()` for i18n (CSP-compliant)
> - **Explicit Completion** – Step 4 no longer auto-completes; uses "Mark Setup Complete" button via AJAX
> - **New Hooks** – `wp_mcp_ai_onboarding_presets` filter, `wp_mcp_ai_onboarding_presets_seeded` action
> - **22 PHPUnit Tests** – Preset validation, assistant seeding, duplicate prevention, model resolution
> - **See**: [README.md Getting Started Wizard](../README.md#-installation), [CHANGELOG.md](../CHANGELOG.md)

> **📌 MARCH 19, 2026 UPDATE:** 🏥 **HEALTHCARE DICOM IMAGING VIEWER — FULL MANAGER REBUILD**
> - **Black Images Fixed** — `csDicomImageLoader.external.cornerstone` link now correctly wired; auto-VOI from pixel min/max for studies without `WindowCenter`/`WindowWidth` tags
> - **Multi-Study Upload Fixed** — All uploaded studies now appear in the browser (was: only last study shown after a multi-file batch)
> - **4-Tab Manager** — Studies (search/filter bar) · AI Tools · Audit Log · Documentation
> - **W/L Clinical Presets** — 11 presets for CT (Soft Tissue / Lung / Brain / Bone / Abdomen / Liver / Mediastinum), MR (Brain / Spine / Soft Tissue), PET (SUV Max)
> - **Extra Viewer Tools** — Flip H/V, Rotate CW/CCW, PNG screenshot export; keyboard shortcuts (Arrow keys, R reset, I invert)
> - **AI Interpretation** — `POST /imaging/interpret` REST endpoint; Tools tab form auto-fills UID from open study
> - **Accessible Delete** — Inline confirmation row replaces non-accessible `window.confirm`
> - **Stats Bar** — Total studies, modality breakdown, storage used — populated from `GET /imaging/stats`
> - **In-app Documentation Tab** — Keyboard shortcut reference, W/L presets table, DICOM modality codes, full REST API reference, Privacy & HIPAA notes
> - **New Doc**: [features/healthcare-imaging-viewer.md](features/healthcare-imaging-viewer.md)

> **📌 MARCH 16, 2026 UPDATE:** 🗂️ **QUICK TOOL SELECTION PRESETS – BROAD REGISTRY COVERAGE**
> - **Quick Tool Presets Expanded** – historical preset expansion on the assistant CPT edit page; exact coverage should now be verified against the live registry
> - **New Preset** – `📋 Registration & Compliance`: registration lifecycle, regulated products, compliance certificates, authority submission, NMRA/MOHAP sync
> - **20+ Updated Presets** – E-commerce (Shopify), Communication (Discord/Slack/Teams/Apple/Telegram/WhatsApp/Messenger/Google Chat), Development (tool scaffolding), Files (cloud storage/PDF/Excel), SEO (social listening/competitor analysis), Site Management (page builder sections), Healthcare (health metrics/vitals import), Sales/CRM, Finance, and more
> - **Current Count Note**: May 2026 public framing is ~830 tools (~195 base + ~635 Pro); live registry remains authoritative

> **📌 MARCH 15, 2026 UPDATE:** 🔒 **SECURITY HARDENING + CHANNEL FIXES + v1.1.4**
> - **Security** – AES-256-GCM encryption, finfo fail-closed, Discord replay protection, HTTPS enforcement, ZIP bomb guard, OCR info-disclosure fix
> - **Chat Channels** – Fixed Slack @mentions, Google Chat routing/OIDC, Teams multi-connection + OAuth 1-click, Telegram typing indicator + slash commands
> - **Telegram Mini App** – Connection-assigned assistant for doctor tab, Markdown HTML rendering for AI replies, vitals log import improved
> - **AI Providers** – Gemini embedding-001 + 9 task types + output_dimensionality; AI-powered product actualization (Gemini/OpenAI)
> - **PDF Generation** – pdfkit/cheerio/docx/exceljs bundled; no server-side node_modules needed
> - **WordPress.org** – .gitattributes excluded from ZIPs, composer.json included with vendor/, languages/ directory created
> - **Version:** 1.1.4 (released March 2026)

> **📌 MARCH 2, 2026 UPDATE:** 📱 **TELEGRAM MINI APP ENHANCEMENT PROPOSAL** ⭐⭐
> - **Comprehensive Telegram Mini App Enhancement Proposal** - Full integration with Telegram Bot Platform features
> - **Monetization Strategy** - Stars payments, subscriptions, third-party payments (WooCommerce/Stripe)
> - **All 23 Pro Toolkits** mapped to Mini App interface with visual toolkit browser and tool execution forms
> - **New Telegram Features** - Inline mode, deep linking, payment webhooks, full-screen mode
> - **10 New Tools** proposed - Payment, inline mode, and enhanced bot management tools
> - **4-Phase Roadmap** - 14 weeks, 200 estimated hours
> - **See**: [TELEGRAM_MINI_APP_ENHANCEMENT_PROPOSAL.md](project/proposals/TELEGRAM_MINI_APP_ENHANCEMENT_PROPOSAL.md)

> **📌 FEBRUARY 17, 2026 UPDATE:** 🧹 **ROOT MARKDOWN FILES CONSOLIDATION** ⭐
> - **Markdown File Review Complete** - Reviewed and consolidated all root markdown files
> - **Files Moved to docs/architecture/**: 2 technical analysis documents
>   - Canvas Packaging Analysis (304 lines) - Pre-packaging size impact analysis
>   - Pro Plugin Size Optimization (185 lines) - Size reduction from 87MB to 33MB
> - **Root Directory Cleaned**: Maintains only 3 essential files (README.md, CHANGELOG.md, CONTRIBUTING.md)
> - **Documentation Updated**: Architecture README updated with new Technical Analyses section
> - **Naming Standardized**: Converted to lowercase-with-hyphens for consistency
> - **No Broken Links**: Verified all references, no external links to moved files
> - **See**: [MARKDOWN_CONSOLIDATION_2026-02.md](history/2026/implementations/MARKDOWN_CONSOLIDATION_2026-02.md)
> - **Architecture Docs**: [Canvas Analysis](developer/architecture/canvas-packaging-analysis.md) | [Size Optimization](developer/architecture/pro-plugin-size-optimization.md)

> **📌 FEBRUARY 13, 2026 UPDATE:** 🎯 **TOOL ENHANCEMENT ANALYSIS** ⭐⭐⭐
> - **Research Pattern Enhancement Analysis Complete** - Comprehensive review of all 533+ tools for multi-step orchestration
> - **Pattern: Web Search → Source Collection → AI Synthesis → Report Generation**
> - **Key Findings:**
>   - 14 tools already using pattern (research_product, research_post, etc.)
>   - 15 high-priority candidates identified (content_recommendation_engine, seo_meta_optimizer, suggest_best_model)
>   - 20+ medium-priority candidates for future enhancement
>   - 80+ tools not suitable for this pattern (CRUD, calculations, specific APIs)
> - **Expected Impact:**
>   - 40% improvement in content recommendation relevance
>   - Better SERP performance with current keyword trends
>   - Always up-to-date model recommendations
>   - Positive ROI within 5 months
> - **Implementation Plan:**
>   - Phase 1: 3 critical tools (2 weeks)
>   - Phase 2: 3 high-value tools (2 weeks)
>   - Phase 3: Content tools (2 weeks)
>   - Phase 4: Refinement (2 weeks)
>   - Total effort: 8 weeks, $23,000 estimated cost
> - **New Documentation:**
>   - [RESEARCH_PATTERN_EXECUTIVE_SUMMARY.md](history/2026/implementations/RESEARCH_PATTERN_EXECUTIVE_SUMMARY.md) - Executive summary (12KB)
>   - [RESEARCH_PATTERN_ENHANCEMENT_ANALYSIS.md](history/2026/implementations/RESEARCH_PATTERN_ENHANCEMENT_ANALYSIS.md) - Full analysis (32KB)
>   - [RESEARCH_PATTERN_IMPLEMENTATION_GUIDE.md](developer/research-pattern-implementation-guide.md) - Developer guide (29KB)
> - **Reference Implementation:** `/addons/pro/includes/tools/class-wp-mcp-ai-tool-research-product.php`
> - **Recommendation:** Proceed with phased implementation

> **📌 FEBRUARY 12, 2026 UPDATE:** 🧹
> - **Root Directory Organization Complete** - Final cleanup and consolidation
> - **3 Fix Summaries Archived**: Product Research fixes and Variable Product fix moved to `/archive/2025/fixes/`
> - **Root Now Contains**: Only 3 essential files (README.md, CHANGELOG.md, CONTRIBUTING.md)
> - **Archive Updated**: Created comprehensive README for `/archive/2025/fixes/` (22 files total)
> - **References Updated**: README.md and CHANGELOG.md now point to detailed docs in `/docs/fixes/`
> - **No Content Lost**: All fix summaries preserved in archive with full cross-references to detailed documentation
> - **Improved Navigation**: Clear separation between current docs and historical summaries
> - **See**: [Archive Fixes README](../archive/2025/fixes/README.md)

> **📌 FEBRUARY 6, 2026 UPDATE (LATEST):** ⭐⭐⭐⭐
> - **🔍 COMPREHENSIVE GAP ANALYSIS COMPLETE** - Full plugin review identifying security, architecture, and quality improvements
> - **📊 Overall Grade: A- (92/100)** - Production-ready with minor recommendations
> - **🔐 Security Analysis:**
>   - ✅ Clarified: REST endpoints with `__return_true` are intentional (CORS preflight, federation discovery)
>   - ⚠️ High Priority: Missing rate limiting on Federation Directory endpoints (allows enumeration)
>   - ⚠️ Medium Priority: CORS wildcard policy (acceptable with authentication, enhance in v1.2.0)
>   - ✅ Strong Foundation: Encryption, input sanitization, SQL injection prevention, file upload security
> - **🏗️ Architecture Findings:**
>   - 695 PHP files in `/includes/` - recommend organization into domain subdirectories
>   - Heavy singleton usage - gradual migration to DI Container recommended
>   - 50+ REST routes - recommend centralized permission registry
> - **✅ Testing: 85% coverage** - 753 test files, security tests exist, integration tests comprehensive
> - **📚 Documentation: 95/100** - Excellent (120+ markdown files) with minor gaps (threat model needed)
> - **🎯 Priority Actions for v1.1.1:**
>   - 🔴 Add rate limiting to Federation Directory (4-6h)
>   - 🔴 Document threat model in SECURITY.md (4-6h)
>   - 🔴 Add security tests for rate limiting (4-6h)
> - **New Documentation:**
>   - [GAP_ANALYSIS_COMPREHENSIVE_2026-02-06.md](project/code-reviews/GAP_ANALYSIS_COMPREHENSIVE_2026-02-06.md) - Full gap analysis (18KB)
>   - [IMPLEMENTATION_GUIDE_GAP_ANALYSIS_2026-02-06.md](project/code-reviews/IMPLEMENTATION_GUIDE_GAP_ANALYSIS_2026-02-06.md) - Actionable implementation guide (20KB)
> - **See Previous Update Below** for February 6 security code review
>
> **📌 FEBRUARY 6, 2026 UPDATE (EARLIER):** ⭐⭐⭐
> - **Slash Commands & Workflow System Complete** - Phase 1 & 2 with 21 commands, 7 workflows, REST API integration
> - **Chat Channels Toolkit Production Ready** - 21 tools across 6 platforms (Telegram, WhatsApp, Slack, Discord, Teams, Messenger)
> - **WebChat Rooms Implemented** - Real-time collaborative rooms with AI assistant assignment, message persistence, WebRTC support
> - **Pro Toolkit Commands** - 21 specialized slash commands for E-commerce, Social Media, and Video Production toolkits
> - **Automated Workflows** - 7 pre-built workflow templates for cart recovery, social campaigns, video marketing, inventory management
> - **Documentation Updated** - README.md and CHANGELOG.md updated with all new features
> - **See**: [SLASH_COMMANDS_GUIDE.md](user-guides/slash-commands/SLASH_COMMANDS_GUIDE.md), [PRO_TOOLKIT_SLASH_COMMANDS.md](user-guides/slash-commands/PRO_TOOLKIT_SLASH_COMMANDS.md), [CHAT_CHANNELS_TOOLKIT.md](../addons/pro/docs/CHAT_CHANNELS_TOOLKIT.md)
> - **Complete Security Code Review & Verification** - All critical security vulnerabilities resolved!
> - **Security Status**: ✅ EXCELLENT (95/100) - Up from 93/100 in January
> - **4 Critical/High Issues FIXED**: SSRF, CSRF, XSS, Authorization
> - **2 Medium Issues DOCUMENTED**: CORS wildcard and rate limiting (acceptable with current authentication)
> - **Grade Improvement**: A- (93/100) → A (95/100)
> - **Production Status**: ✅ **APPROVED FOR IMMEDIATE DEPLOYMENT**
> - **New Documentation**: 
>   - [CODE_REVIEW_2026-02-06.md](history/2026/CODE_REVIEW_2026-02-06.md) - Comprehensive review (23KB)
>   - [SECURITY_FIXES_2026-02-06.md](history/2026/implementation-summaries/SECURITY_FIXES_2026-02-06.md) - Security fix details (13KB)
> - **Roadmap Updated**: Future security enhancements added to v1.2.0
> - **Response Time**: ~1 week from identification to fix ✅ **Excellent**

> **📌 FEBRUARY 5, 2026 UPDATE:** ⭐⭐⭐
> - **Major Documentation Reorganization Complete** - Root directory and docs/ cleaned and consolidated
> - **Root Directory**: 46 markdown files → 3 essential files (README.md, CHANGELOG.md, CONTRIBUTING.md)
> - **Archived**: 50+ files from root → `/archive/2025/` (Phase 6, fixes, status reports, slash commands, workflow builder, production)
> - **Docs Consolidated**: 19 duplicate/outdated files → `/docs/archive/2025/` (DeepSeek V4, WordPress.org, Pro Dashboard, Pro Toolkit)
> - **Archive Indexes Created**: Comprehensive navigation in both archive directories
> - **No Content Lost**: All information preserved with organized indexes for reference
> - **Improved Navigation**: Focus on current, maintained documentation
> - **See**: [Root Archive](../archive/README.md), [Docs Archive](history/archive/2025/README.md)

> **📌 FEBRUARY 5, 2026 UPDATE (EARLIER):** ⭐
> - **NPM Package Distribution Documentation Complete** - Comprehensive analysis for extracting JavaScript components as standalone NPM packages
> - **4 Strategic Documents**: Strategy blueprint, extraction guide, component analysis, quick reference (1,582 lines)
> - **67 JavaScript Files Analyzed**: 15+ extractable components identified with priority rankings
> - **Key Finding**: YES - Multiple components ready for NPM distribution with minimal/zero modifications
> - **High Priority Components**: Markdown renderer (0/10 WP dependency), event system (0-2/10), storage utilities (1/10)
> - **Timeline**: 8-12 weeks for first three packages, 2-3 weeks for pilot
> - **Start Here**: [NPM_PACKAGE_DISTRIBUTION.md](project/releases/NPM_PACKAGE_DISTRIBUTION.md) → [Full Documentation](project/releases/npm-packages/README.md)

> **📌 FEBRUARY 1, 2026 UPDATE:** ⭐
> - **PHPCS Documentation Suite Complete** - Comprehensive PHPCS compliance documentation added
> - **7 PHPCS Documents**: Master index, flowchart, implementation plan, quick reference, detailed analysis, summaries
> - **667 Violations Analyzed**: 91 fixable, 127 to suppress, 469 intentional
> - **Implementation Status**: Phase 1 complete (file upload security, privacy compliance verified)
> - **January 2026 Fixes**: 16 critical security errors resolved
> - **Start Here**: [PHPCS_DOCUMENTATION_INDEX.md](history/archive/2026/fixes/phpcs/PHPCS_DOCUMENTATION_INDEX.md)

> **📌 JANUARY 31, 2026 UPDATE:** 
> - **Root Directory Organization Complete** - 5 documentation files moved from root to appropriate docs/ subdirectories
> - **Files Moved**: FEDERATION_SETUP_GUIDE.md → docs/guides/admin/, FEDERATION_DIRECTORY_DEBUG.md → docs/fixes/federation/, README-MULTI-AGENT-SYSTEM.md → docs/features/multi-agent/, PRODUCTION_COMPOSER.md → docs/deployment/
> - **Root Now Contains**: Only 3 essential documentation files (README.md, CHANGELOG.md, CONTRIBUTING.md)
> - **WordPress.org Plugin Check Review Complete** - Comprehensive compliance audit completed, plugin READY for WordPress.org submission
> - **Overall Status**: ✅ COMPLIANT - All WordPress.org requirements met
> - **New Documentation**: [WORDPRESS_ORG_PLUGIN_CHECK_REPORT.md](operations/compliance/WORDPRESS_ORG_PLUGIN_CHECK_REPORT.md) - Complete review report
> - **Key Findings**: All 12 compliance categories PASS, no blocking issues, comprehensive external services disclosure
> - **Recommendation**: Plugin can be confidently submitted to WordPress.org plugin directory

> **📌 JANUARY 30, 2026 UPDATE:** 
> - **Repository Organization Complete** - Root directory cleaned, 7 implementation docs moved to `docs/implementation-history/2026/january/`
> - **Files Moved**: IMPLEMENTATION_COMPLETE.md, IMPLEMENTATION_SUMMARY.md, PR_SUMMARY.md, ORCHESTRATION_MODES_ENHANCEMENT_SUMMARY.md, REGULATORY_TOOLKIT_ENHANCEMENT.md, TOOLKIT_ENHANCEMENT_README.md, VISUAL_GUIDE.md
> - **Test Files Organized** - test-toolkit-registry.php → tests/manual/, wpcode-snippet.php → examples/
> - **Proposals Status Tracking** - New comprehensive tracking document: [PROPOSALS_COMPLETION_STATUS.md](project/proposals/PROPOSALS_COMPLETION_STATUS.md)
> - **Repository Documentation** - New guide: [REPOSITORY_ORGANIZATION.md](project/REPOSITORY_ORGANIZATION.md)
> - **64 Proposals Tracked**: 18 complete (28%), 6 in progress (9%), 40 pending (63%)
> - **Root Now Contains**: Only 8 essential files (README, CHANGELOG, CONTRIBUTING, SECURITY, LICENSE, BUILD, DEPENDENCIES_BUNDLING, CODEOWNERS)

> **📌 JANUARY 23, 2026 UPDATE:** 
> - **Tool Count Documentation Updated** - Historical January 2026 count sweep; superseded by the May 17, 2026 Rev 2.0 fact sheet
> - **Current Framing**: ~830 tools total (~195 base + ~635 Pro); live registry remains authoritative
> - **Files Updated in Rev 2.0 follow-up**: README.md, docs/DOCUMENTATION_INDEX.md, docs/getting-started/USE_CASES_AND_QUICKSTARTS.md, docs/getting-started/_USE_CASES_FACT_SHEET.md
> - **Verified**: Current counts reconcile against readme.txt 1.1.18 and live-code sanity checks

> **📌 JANUARY 22, 2026 UPDATE:** 
> - **Documentation Consolidation Complete** - Menu-related documentation consolidated
> - **Menu Fixes Consolidated** - 6 files merged into comprehensive guide at `docs/fixes/menu-fixes/MENU_FIXES_CONSOLIDATED.md`
> - **Files Removed from Root**: MENU_FIX_SUMMARY.md, MENU_REORGANIZATION_SUMMARY.md, MENU_STRUCTURE_VISUAL.md, REMOTE_SITES_MENU_FIX.md, REMOTE_SITES_MENU_FIX_VISUAL.md, PR_SUMMARY.md
> - **Feature Docs Organized** - TOOLKIT_MEMORY_TRACKING.md moved to `docs/features/`
> - **Root Directory Even Cleaner** - Only 6 essential documentation files remain in root

> **📌 JANUARY 18, 2026 UPDATE:** 
> - **PR #2990 - Tool Preset Multiplier Fix** - Fixed broken "Apply Preset" button on Token Manager page
> - **Root Cause**: Tool registry returned empty array during preset application
> - **Solution**: Refactored to iterate through tool categories first (200+ tools), then check registry
> - **Documentation**: Complete fix details and testing plan in `docs/fixes/`
> - **Root Directory Cleanup** - Removed duplicate FIX_SUMMARY.md from root, consolidated into docs/fixes/

> **📌 JANUARY 13, 2026 UPDATE:** 
> - **PR #2883 Review & Integration** - Gmail OAuth UX enhancement documented, auto-display redirect URI in admin
> - **Root Directory Organization** - 14 MD files moved from root to proper subdirectories
> - **Migration Reports Organized** - 9 files moved to `docs/implementation-history/2026/migrations/`
> - **Fix Documentation Consolidated** - Gmail OAuth files consolidated, FlowHub fixes moved to `docs/fixes/`
> - **Root Now Clean** - Only 6 essential files remain in repository root

> **📌 JANUARY 8, 2026 UPDATE (WEEK 2):** 
> - **Complete Code Review & Gap Analysis** - Comprehensive audit completed. Grade: A- (93/100). Production ready! See [CODE_REVIEW_AND_GAP_ANALYSIS_2026-01-08.md](project/code-reviews/CODE_REVIEW_AND_GAP_ANALYSIS_2026-01-08.md)
> - **Development Dependencies Removed** - Repository now production-ready with `composer install --no-dev` completed
> - **Root Directory Reorganization** - 19 temporary fix documents consolidated. See [Root Directory Consolidation](history/2026/ROOT-DOCS-REORGANIZATION.md)

> **📌 JANUARY 6, 2026 UPDATE (WEEK 2)**: 
> - **Compliance posture documentation added** - historical ISO 27001, SOC 2, and HIPAA framework work landed; current docs avoid unbacked percentage claims and point operators to posture references
> - **Pro CPT Documentation** - Events, Quizzes, and Places (21 tools total)
> - **Root Directory Organization** - Moved 25 files to organized subdirectories
> - **Pro Dashboard Modernization** - Singleton pattern with industry standards
> - **PM Assistant Fixes** - 6 critical modal and chat fixes
> - **WordPress 6.7+ Compatibility** - Translation timing fixes
> - **Text Domain Migration** - Complete migration to mcp-ai-wpoos (12,773 instances)
> - **Production Ready** - Dev dependencies removed from vendor

> **📌 JANUARY 3, 2026 UPDATE**: Gap Documentation Review completed - 100% high-priority completion achieved! All 10 critical items complete including Code Coverage Dashboard. Overall quality score: 98/100 (up from 95/100). Production ready with A+ grade. See [Gap Documentation Review Summary](history/2026/implementations/GAP_DOCUMENTATION_REVIEW_SUMMARY.md) and [Full Status Update](history/2025/summaries/GAP_DOCUMENTATION_STATUS_UPDATE_2026-01-03.md) for details.

> **📌 JANUARY 2, 2026 UPDATE**: Code Review and Root Directory Organization completed. Historical tool count verification completed; current May 2026 framing is ~830 tools (~195 base + ~635 Pro). Repository organization improved - moved 8 fix/implementation files from root to proper docs/ subdirectories. See [Code Review Summary](history/2025/code-reviews/CODE_REVIEW_SUMMARY_2026-01-02.md) and [Organization Summary](history/2025/documentation/ROOT_DIRECTORY_ORGANIZATION_2026-01-02.md) for details.

> **📌 DECEMBER 29, 2025 UPDATE**: Comprehensive documentation review completed - 659 files reviewed, 100% feature coverage verified, zero significant gaps found. Overall documentation grade A (95/100). See [Documentation Review Summary](history/2026/implementations/DOCUMENTATION_REVIEW_SUMMARY.md) and [Full Review](history/2025/documentation/DOCUMENTATION_REVIEW_2025-12-29.md) for details.

> **📌 DECEMBER 25, 2025 UPDATE**: Complete codebase review performed - Full PHP/JS linting, security scan, architecture assessment. Overall grade A- (92/100) - Production Ready. See [Comprehensive Code Review](history/2025/code-reviews/COMPREHENSIVE_CODE_REVIEW_2025-12-25.md) and [Summary](history/2025/code-reviews/CODE_REVIEW_SUMMARY_2025-12-25.md) for details.

---

## 🆕 May 2026 — Phase 7 Gap-Fill: Orchestration Hub, Platform Comparison, Quickstart Workflow

### New documents (Phase 7 gap-fill)

- **[docs/orchestration-reference.md](reference/orchestration/orchestration-reference.md)** ⭐ **NEW** — Canonical orchestration documentation hub. 2-paragraph NV oOS overview, links to every orchestration-relevant doc, full Phase 1 Observability reference (Run Timeline, Layer I Prompt Injection Detector, Structured Output Guardrail, OTel span exporter), full Phase 2 HITL reference (`request_user_approval` tool, `WP_MCP_AI_Approval_Queue`, REST `/mcp-ai/v1/approvals/*`, admin Approvals page), and Phase 3–6 roadmap table. Distinct from [`docs/ORCHESTRATION_REFERENCE.md`](reference/orchestration/ORCHESTRATION_REFERENCE.md) (the deep infrastructure reference).
- **[project/proposals/orchestration-platform-comparison.md](project/proposals/orchestration-platform-comparison.md)** ⭐ **NEW** — NV oOS vs LangGraph vs CrewAI vs AutoGen vs OpenAI Agent Builder vs n8n-AI. 15-row feature matrix covering platform type, LLM provider support, tool count, MCP, A2A, HITL, visual DAG, durable execution, OTel, prompt injection detection, structured output, memory, deployment, WordPress/WooCommerce integration, and license. Includes an honest "where others lead" assessment.
- **[docs/quickstart-workflow.md](getting-started/quickstart-workflow.md)** ⭐ **NEW** — "Build your first workflow in 10 minutes" tutorial. Creates an assistant, enables `write_post` + `request_user_approval`, writes a system prompt, triggers the HITL loop from the chat UI, reviews the approval request in **NV oOS → Approvals**, approves, and watches the post publish. Welcoming tone; H2/H3 headings, numbered steps, code blocks.

---

## 🆕 May 2026 — LLM Harnessing GA, Slash Commands, Chat Memory Drawer, Transcript Mining, Pro Packages Tier 5

### New and updated documents (May 3–4, 2026)

- **[docs/llm-harness.md](features/llm-harness.md)** ⭐ **UPDATED** — LLM Harnessing Subsystem Layers A–H end-to-end reference, Quick Start, harness profile schema, all hooks, Pro Layer H curriculum export.
- **[docs/features/memory/transcript-mining.md](features/memory/transcript-mining.md)** ⭐ **NEW** — Retroactive Transcript Mining: background job, REST API (3 endpoints), `mine_agent_memory` `transcripts` source, provenance metadata, de-duplication, filters, admin UI, PHPUnit coverage.
- **[docs/features/memory/chat-client-integration.md](features/memory/chat-client-integration.md)** ⭐ **UPDATED** — G-series completion (G2 audit tab, G3 badge, G6 pagehide, G8 SSE frame, G11 export); two-gates section (`wp_mcp_ai_chat_memory_enabled` filter + per-user meta).
- **[docs/features/slash-commands-guide.md](features/slash-commands-guide.md)** ⭐ **NEW** — Complete reference for all 24 base + 8 Pro slash commands with capability, aliases, and description. Replaces the dated Phase 1 guide for day-to-day reference.

---

## 🆕 July 2026 — Security Infrastructure, Framework-Agnostic Core, Status Page, Agent Skills, Algorave

### New and updated documents (July 23–29, 2026)

- **[docs/operations/production-hardening-guide.md](operations/production-hardening-guide.md)** ⭐ **NEW** — Step-by-step production hardening checklist: WAF, OAuth lockdown, DICOM requirements. (July 28, 2026)
- **[docs/developer/api-key-encryption.md](developer/api-key-encryption.md)** ⭐ **NEW** — API key encrypted-at-rest storage with key rotation. (July 28, 2026)
- **[docs/developer/dicom-phi-handling.md](developer/dicom-phi-handling.md)** ⭐ **NEW** — DICOM/healthcare PHI auto-detection and redaction. (July 28, 2026)
- **[docs/reference/admin/security-settings.md](reference/admin/security-settings.md)** ⭐ **NEW** — Security admin settings reference. (July 28, 2026)
- **[docs/project/proposals/014-status-page-maintenance-incident-communication-implementation-plan.md](project/proposals/014-status-page-maintenance-incident-communication-implementation-plan.md)** ⭐ **NEW** — Status page, maintenance announcements, and incident communication workflow plan. (July 27, 2026)
- **[SECURITY.md](../SECURITY.md)** ⭐ **UPDATED** — Production hardening guide link, security documentation index. (July 28, 2026)
- **[SECURITY_AUDIT_REPORT.md](../SECURITY_AUDIT_REPORT.md)** ⭐ **UPDATED** — 13-layer security audit findings (27 issues: 2 Critical, 7 High, 11 Medium, 7 Low). (July 28, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.42 latest updates section, repository map updated.
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.42 section with full PR-level detail.
- **[CLAUDE.md](../CLAUDE.md)** ⭐ **UPDATED** — Security infrastructure section, framework-agnostic core section, context files, troubleshooting.
- **[AGENTS.md](../AGENTS.md)** ⭐ **UPDATED** — Zed agent skills, coding-time vs runtime skills distinction, context-loading updates.
- **[.github/copilot-instructions.md](../.github/copilot-instructions.md)** ⭐ **UPDATED** — Repository structure, key technologies, documentation count.
n#### New Audit & Compliance Docs

- **[docs/reference/orchestration/orchestration-harness-reference.md](reference/orchestration/orchestration-harness-reference.md)** ⭐ **NEW** — Authoritative reference for all 10 harness layers, orchestration, protocols, security, and 2026 standards alignment.
- **[docs/operations/compliance/EU_AI_ACT_2026.md](operations/compliance/EU_AI_ACT_2026.md)** ⭐ **NEW** — EU AI Act compliance mapping (Articles 13-15, 50, 52).

#### New Harness & Orchestration Classes (v1.1.51 gap remediation)

- 6 new PHP classes: Output Guardrail (LLM05), Citation Verifier (LLM09), Model Integrity Verifier (LLM03), Semantic Cache, Canary Deployment, Red Teaming scripts.
- Harness init updated to register Output Guardrail and Citation Verifier subscribers.
- Harness profile expanded with `output_guard` and `citation_verify` sections.
- Workflow Engine V2 graduated from feature-flag to GA (enabled by default).
- Composer scripts: `security:red-team` and `security:red-team:php`.
- **[.context/security-checklist.md](../.context/security-checklist.md)** ⭐ **UPDATED** — New security infrastructure class references.
- **[.context/conventions.md](../.context/conventions.md)** ⭐ **UPDATED** — lib/core naming patterns.
- **[MAINTAINER_MAP.md](../MAINTAINER_MAP.md)** ⭐ **UPDATED** — New directories, security docs, lib/core section.
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.42 entry.
- **[docs/ROADMAP.md](ROADMAP.md)** ⭐ **UPDATED** — v1.1.42 released section.

---

## 🆕 July 2026 — OKF Integration, Security Compliance, Playbook Sync, Dependency Bumps

### New and updated documents (July 20–22, 2026)

- **[docs/features/okf-integration.md](features/okf-integration.md)** ⭐ **NEW** — OKF v0.1 engine, 6 MCP tools, skill conformance. (July 20, 2026)
- **[docs/features/compliance-security-fixes-2026-07.md](features/compliance-security-fixes-2026-07.md)** ⭐ **NEW** — 11 HIGH/P0 security fixes from compliance review: HMAC policy tokens, health endpoint auth-gating, ZIP validation, CSRF nonces, SRI hashes. (July 20, 2026)
- **[docs/project/proposals/OKF_INTEGRATION_PROPOSAL.md](project/proposals/OKF_INTEGRATION_PROPOSAL.md)** ⭐ **NEW** — Open Knowledge Format integration proposal (Phases 1–8). (July 20, 2026)
- **[docs/project/proposals/compliance-security-fixes-2026-07-19.md](project/proposals/compliance-security-fixes-2026-07-19.md)** ⭐ **NEW** — Compliance security implementation plan with 15 issues. (July 19, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.41 entries for OKF, security, playbook sync, dependency bumps.
- **[docs/ROADMAP.md](ROADMAP.md)** ⭐ **UPDATED** — v1.1.41 released section with full delivery list.
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.41 section with full PR-level detail.
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.41 latest updates section.
- **[CLAUDE.md](../CLAUDE.md)** ⭐ **UPDATED** — OKF engine section, security patterns, tool count bump.
- **[AGENTS.md](../AGENTS.md)** ⭐ **UPDATED** — OKF skill conformance, cross-references.
- **[.context/tool-registry.md](../.context/tool-registry.md)** ⭐ **UPDATED** — OKF tools, count bump.
- **[.context/security-checklist.md](../.context/security-checklist.md)** ⭐ **UPDATED** — HMAC tokens, realpath containment, admin-post CSRF patterns.
- **[.context/conventions.md](../.context/conventions.md)** ⭐ **UPDATED** — directory tree, tool counts.
- **[.github/copilot-instructions.md](../.github/copilot-instructions.md)** ⭐ **UPDATED** — OKF architecture, tool counts.
n#### New Audit & Compliance Docs

- **[docs/reference/orchestration/orchestration-harness-reference.md](reference/orchestration/orchestration-harness-reference.md)** ⭐ **NEW** — Authoritative reference for all 10 harness layers, orchestration, protocols, security, and 2026 standards alignment.
- **[docs/operations/compliance/EU_AI_ACT_2026.md](operations/compliance/EU_AI_ACT_2026.md)** ⭐ **NEW** — EU AI Act compliance mapping (Articles 13-15, 50, 52).

#### New Harness & Orchestration Classes (v1.1.51 gap remediation)

- 6 new PHP classes: Output Guardrail (LLM05), Citation Verifier (LLM09), Model Integrity Verifier (LLM03), Semantic Cache, Canary Deployment, Red Teaming scripts.
- Harness init updated to register Output Guardrail and Citation Verifier subscribers.
- Harness profile expanded with `output_guard` and `citation_verify` sections.
- Workflow Engine V2 graduated from feature-flag to GA (enabled by default).
- Composer scripts: `security:red-team` and `security:red-team:php`.


## 🆕 July 2026 — Content Format Awareness, Research Pipeline, Settings Credential Split, Model Catalog, Provider Parity, SSE Fixes

### New and updated documents (July 15, 2026)

- **[docs/features/content-format-awareness.md](features/content-format-awareness.md)** ⭐ **NEW** — Content format detection and preservation across post-modifying tools.
- **[docs/features/research-paper-store-pipeline.md](features/research-paper-store-pipeline.md)** ⭐ **NEW** — Research → Paper Store → WordPress Draft pipeline architecture.
- **[docs/features/demo-video-pipeline.md](features/demo-video-pipeline.md)** ⭐ **NEW** — Automated demo video pipeline with AI narration.
- **[docs/features/settings-credential-split.md](features/settings-credential-split.md)** ⭐ **NEW** — Two-option credential isolation architecture.
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.40 entries expanded with all post-release changes.
- **[docs/ROADMAP.md](ROADMAP.md)** ⭐ **UPDATED** — v1.1.40 released section with full delivery list.
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.40 section with full PR-level detail across 8 categories.
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.40 latest updates section, provider count fixes, consolidated sections.
- **[CLAUDE.md](../CLAUDE.md)** ⭐ **UPDATED** — version bump, settings credential split guidance.
- **[⁠.context/settings-storage.md](../.context/settings-storage.md)** ⭐ **NEW** — Agent context for settings storage architecture.

---

## 🆕 July 2026 — Meta-Harness Auto-Optimization, Agent Delegation Rework, Pro SPA v2 Polish, Tool Presets Refactor, CRM Enhancements

### New and updated documents (July 10–13, 2026)

- **[docs/features/meta-harness-auto-optimization.md](features/meta-harness-auto-optimization.md)** ⭐ **NEW** — Meta-Harness auto-optimization system: Trace Store, Trace Capture, Harness Search Engine, Pro Coding-Agent Proposer, Cues, Population, Auto-Deploy, DSpark, and test infrastructure across all 7 phases.
- **[docs/features/agent-delegation-system.md](features/agent-delegation-system.md)** ⭐ **NEW** — Agent delegation architecture: inline execution, REST chat dispatch, cron resilience with retry, `spawn_cron()` deferred execution, name-based agent resolution, tasks drawer wire-up.
- **[docs/features/pro-spa-v2.md](features/pro-spa-v2.md)** ⭐ **UPDATED** — Post-v1.1.38 Pro SPA v2 fixes and polish: vector store, autocomplete, cost badges, `allowSensitiveTools`, tool result rendering, auto-save transcripts, attachments + storage, tasks drawer toolbar, speech/audio, capability flags, usage badges, sidebar/media, system prompt, layout/mobile.
- **[docs/features/tool-presets-system.md](features/tool-presets-system.md)** ⭐ **NEW** — Tool presets system: essentials layers, deduplication, auto-upgrade for validated variants, SSE adapter fixes, `tool_call_id` fallback handling.
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.39 entries added covering all post-release changes.
- **[docs/ROADMAP.md](ROADMAP.md)** ⭐ **UPDATED** — v1.1.39 released section with capability snapshot update.
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.39 section with full PR-level detail across 7 categories.
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.39 latest updates section, version bump, duplicate section cleanup.

---

## 🆕 September 2026 — v1.1.81: Shopify UCP Tool Routing, FlowHub Connections, JobNavigator CRM, OpenTerminal Financial Resilience

### New and updated documents (September 17, 2026, v1.1.81)

- **[docs/project/plans/v1.1.81-docs-catch-up.md](project/plans/v1.1.81-docs-catch-up.md)** ⭐ **NEW** — v1.1.81 docs & release catch-up plan (PR window #6634–#6643, +13 Pro tools, stale 1.1.79 ZIP removal, OI-1 groups 16–18 recorded).
- **[docs/developer/crm-toolkit-jobnavigator-adoption-plan.md](../developer/crm-toolkit-jobnavigator-adoption-plan.md)** ⭐ **NEW** (in-window, PR #6636) — JobNavigator CRM adoption plan: stage history, dedup, reply signals, handover, tracked links.
- **[docs/project/plans/financial-toolkit-openterminal-lessons-plan.md](project/plans/financial-toolkit-openterminal-lessons-plan.md)** ⭐ **NEW** (in-window, PR #6639) — OpenTerminal financial-toolkit resilience lessons.
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.81 highlights + latest updates (Shopify UCP tool routing + image cards, FlowHub connections, JobNavigator CRM + Gmail poller, OpenTerminal financial resilience, multi-recipient email).
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — the in-window [1.1.81] section completed with #6635–#6641 + the Versioning block; date 2026-09-17.
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.81 + changelog entry. (September 17, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — version + v1.1.81 recent-updates entry. (September 17, 2026)

## 🆕 September 2026 — v1.1.80: Assistant Portability, Shopify UCP Catalog, Security Usage Monitor, WP-CLI Repair

### New and updated documents (September 15, 2026, v1.1.80)

- **[docs/project/plans/v1.1.80-docs-catch-up.md](project/plans/v1.1.80-docs-catch-up.md)** ⭐ **NEW** — v1.1.80 docs & release catch-up plan (PRs #6621–#6632, full PR-description review + count sweep + stale-ZIP housekeeping). (September 15, 2026)
- **[docs/features/assistant-import-export.md](features/assistant-import-export.md)** ⭐ **NEW** — `nvoos-assistant` bundle format spec (v1), credential-redaction policy, surface reference, hooks, examples (PR #6628). (September 15, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.80 highlights + latest updates (assistant portability, Shopify UCP modes, security usage monitor, WP-CLI repairs, ~1,572 tools, 58 skills). (September 15, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.80] section with PR-level detail; the #6625/#6626 WP-CLI entries moved up from the released [1.1.79] block (they merged after the 1.1.79 packages were built). (September 15, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.80 + changelog entry. (September 15, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — version + v1.1.80 recent-updates entry. (September 15, 2026)
- **[includes/assistants/README.md](../includes/assistants/README.md)** ⭐ **UPDATED** — portability engine added to the folder surface (PR #6628). (September 15, 2026)
- **[docs/operations/security/PROMPT_INJECTION_TESTING.md](operations/security/PROMPT_INJECTION_TESTING.md)** ⭐ **UPDATED** — corrected nav path to the new Security Center Usage Monitor sub-tab (PR #6632). (September 15, 2026)

---

## 🆕 September 2026 — v1.1.79: Imaging Symlink Hardening, Checkout Hardening Tail, Content Graph 1.0.8, Checkout API 0.1.2

### New and updated documents (September 13, 2026, v1.1.79)

- **[docs/project/plans/v1.1.79-docs-catch-up.md](project/plans/v1.1.79-docs-catch-up.md)** ⭐ **NEW** — v1.1.79 docs & release catch-up plan (PRs #6609–#6619 + in-session content-graph 1.0.8 / checkout-api 0.1.2 work, full PR-description review + housekeeping). (September 13, 2026)
- **[plugins/nvoos-content-graph/CHANGELOG.md](../plugins/nvoos-content-graph/CHANGELOG.md)** ⭐ **UPDATED** — v1.0.8: non-EU Stripe checkout fix + already-licensed pre-purchase gate. (September 13, 2026)
- **[addons/checkout-api/CHANGELOG.md](../addons/checkout-api/CHANGELOG.md)** ⭐ **UPDATED** — v0.1.2: vendor-side buyer license emails. (September 13, 2026)
- **[addons/docs-hub/readme.txt](../addons/docs-hub/readme.txt)** ⭐ **UPDATED** — v0.4.5/v0.4.6 wp.org review rounds (PRs #6615/#6617). (September 13, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.79 highlights + latest updates (symlink hardening, checkout hardening tail, content-graph 1.0.8, checkout-api 0.1.2, docs-hub 0.4.6, ~1,568 tools, 56 skills). (September 13, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.79] section with PR-level detail. (September 13, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.79 + changelog entry. (September 13, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.79 entry. (September 13, 2026)

## 🆕 September 2026 — v1.1.78: Slash-Command Rework, DeepSeek V4 Pro Restoration, Checkout Hardening, Legal Consolidation

### New and updated documents (September 12, 2026, v1.1.78)

- **[docs/project/plans/v1.1.78-docs-catch-up.md](project/plans/v1.1.78-docs-catch-up.md)** ⭐ **NEW** — v1.1.78 docs & release catch-up plan (PRs #6597–#6608, full PR-description review + housekeeping). (September 12, 2026)
- **[docs/legal/TERMS-OF-SERVICE.md](legal/TERMS-OF-SERVICE.md)** ⭐ **UPDATED** — consolidated Part A (Products) + Part B (Website/Services/Marketplace), then restructured into three parts for the two-entity seller model (PRs #6599/#6607). (September 11–12, 2026)
- **[docs/legal/API-LICENSES.md](legal/API-LICENSES.md)** ⭐ **NEW** — License & Usage Terms aligned with the consolidated legal set + publishable HTML (PR #6605). (September 11, 2026)
- **[docs/legal/PRIVACY-POLICY.md](legal/PRIVACY-POLICY.md)** ⭐ **UPDATED** — dual-controller rewrite (Unlocked: checkout/licensing/refund/marketplace data; Solutions: website/services data) (PR #6607). (September 12, 2026)
- **[docs/reference/slash-commands/README.md](reference/slash-commands/README.md)** ⭐ **UPDATED** — declarative command registry, tool adapter, and MCP prompts bridge (PR #6604). (September 11, 2026)
- **[includes/slash-commands/README.md](../includes/slash-commands/README.md)** ⭐ **UPDATED** — same rework documented at the source (PR #6604). (September 11, 2026)
- **[plugins/nvoos-content-graph/WPORG-REVIEW-18POINT-SIGNOFF.md](../plugins/nvoos-content-graph/WPORG-REVIEW-18POINT-SIGNOFF.md)** ⭐ **NEW** — wp.org 18-point sign-off for the Content Graph 1.0.7 submission (direct commit `fda3e99c04`). (September 11, 2026)
- **[addons/docs-hub/readme.txt](../addons/docs-hub/readme.txt)** ⭐ **UPDATED** — v0.4.4 contributors, Source Code section, and changelog (PR #6606). (September 12, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.78 highlights + latest updates (slash rework, DeepSeek restoration, checkout hardening, docs-hub 0.4.4, legal consolidation, ~1,568 tools, 56 skills). (September 12, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.78] section with PR-level detail. (September 12, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.78 + changelog entry. (September 12, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.78 entry. (September 12, 2026)

## 🆕 September 2026 — v1.1.77: DeepSeek V4.1 Flash, Base+Pro Gating, Checkout Launch

### New and updated documents (September 11, 2026, v1.1.77)

- **[docs/project/plans/v1.1.77-docs-catch-up.md](project/plans/v1.1.77-docs-catch-up.md)** ⭐ **NEW** — v1.1.77 docs & release catch-up plan (PRs #6551–#6594, full PR-description review + housekeeping). (September 11, 2026)
- **[docs/reference/models/model-update-process-2026-07.md](reference/models/model-update-process-2026-07.md)** ⭐ **UPDATED** — "This Month's Changes (September 10, 2026)" section records the DeepSeek V4.1 Flash refresh (PR #6555). (September 10, 2026)
- **[docs/reference/models/keeping-the-model-catalog-up-to-date.md](reference/models/keeping-the-model-catalog-up-to-date.md)** ⭐ **UPDATED** — "Last reviewed" bump (PR #6555). (September 10, 2026)
- **[plugins/nvoos-content-graph/README.md](../plugins/nvoos-content-graph/README.md)** ⭐ **UPDATED** — v1.0.7: `GET /payments/health` listed in the commerce section (PR #6590). (September 11, 2026)
- **[plugins/nvoos-content-graph/docs/commerce-vendor-api.md](../plugins/nvoos-content-graph/docs/commerce-vendor-api.md)** ⭐ **UPDATED** — `GET /health` contract, 424/502 error semantics, boolean serialization requirement (PR #6590). (September 11, 2026)
- **[addons/checkout-api/README.md](../addons/checkout-api/README.md)** ⭐ **UPDATED** — v0.1.1 status + `GET /health` endpoint row + error-status contract + setup self-check step (PR #6590). (September 11, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.77 highlights + latest updates (DeepSeek refresh, base+pro gating, checkout launch, Wave G, ~1,568 tools, 56 skills). (September 11, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.77] section with PR-level detail. (September 11, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.77 + changelog entry. (September 11, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.77 entry. (September 11, 2026)

## 🆕 September 2026 — v1.1.76: Chat Delivery Formats, Checkout Launch, Security Sweeps, Wave F2 Completions

### New and updated documents (September 10, 2026, v1.1.76)

- **[docs/project/plans/v1.1.76-docs-catch-up.md](project/plans/v1.1.76-docs-catch-up.md)** ⭐ **NEW** — v1.1.76 docs & release catch-up plan (PRs #6504–#6550, full PR-description review + skill bookkeeping + housekeeping). (September 10, 2026)
- **[docs/legal/PRIVACY-POLICY.md](legal/PRIVACY-POLICY.md)** ⭐ **NEW** — US-focused (CCPA/CPRA + GDPR-aware) privacy policy with the "What We Do Not Collect" self-hosted section. (September 10, 2026)
- **[docs/legal/ACCEPTABLE-USE-POLICY.md](legal/ACCEPTABLE-USE-POLICY.md)** ⭐ **NEW** — AI-specific acceptable-use policy (high-risk prohibitions, FTC disclosure duties). (September 10, 2026)
- **[docs/legal/CLICKWRAP-IMPLEMENTATION.md](legal/CLICKWRAP-IMPLEMENTATION.md)** ⭐ **NEW** — Clickwrap enforcement guide (WooCommerce checkout, order-meta consent mu-plugin, policy versioning). (September 10, 2026)
- **[docs/legal/COMPLIANCE-CHECKLIST.md](legal/COMPLIANCE-CHECKLIST.md)** ⭐ **NEW** — Pre-launch compliance tracker (Florida LLC: FDUTPA/FIPA, ISO generative-AI exclusions, recurring calendar). (September 10, 2026)
- **[docs/legal/TERMS-OF-SERVICE.md](legal/TERMS-OF-SERVICE.md)** ⭐ **UPDATED** — §8.4 AI-output disclaimer, Florida governing law, AUP/privacy incorporation. (September 10, 2026)
- **[docs/legal/REFUND-POLICY.md](legal/REFUND-POLICY.md)** ⭐ **NEW** — 30-day money-back guarantee with processing, refund-effects, abuse, and chargeback sections. (September 9, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.76 highlights + latest updates (delivery formats, checkout launch, security sweeps, Wave F2 completions, ~1,568 tools, 56 skills). (September 10, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.76] section with PR-level detail. (September 10, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.76 + changelog entry. (September 10, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.76 entry. (September 10, 2026)

## 🆕 September 2026 — v1.1.75: Telegram Delivery Fixes, Memory Bridge + Complete Checkout, Wave F2 Toolkit Completions

### New and updated documents (September 9, 2026, v1.1.75)

- **[docs/project/plans/v1.1.75-docs-catch-up.md](project/plans/v1.1.75-docs-catch-up.md)** ⭐ **NEW** — v1.1.75 docs & release catch-up plan (PRs #6476–#6502, full PR-description review + housekeeping). (September 9, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.75 highlights + latest updates (delivery credential fixes, memory bridge + Complete checkout, Wave F2 toolkit completions, ~1,568 tools). (September 9, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.75] section with PR-level detail. (September 9, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.75 + changelog entry. (September 9, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.75 entry. (September 9, 2026)

## 🆕 September 2026 — v1.1.74: Calendar Query Fix, Email Formats, Assistant-Prompt Editing, PM + Calendar Ports

### New and updated documents (September 8, 2026, v1.1.74)

- **[docs/project/plans/v1.1.74-docs-catch-up.md](project/plans/v1.1.74-docs-catch-up.md)** ⭐ **NEW** — v1.1.74 docs & release catch-up plan (PRs #6450–#6472, full PR-description review + housekeeping). (September 8, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.74 highlights + latest updates (calendar query fix, email formats, assistant-prompt editing, PM + calendar ports, ~1,568 tools). (September 8, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.74] section with PR-level detail. (September 8, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.74 + changelog entry. (September 8, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.74 entry. (September 8, 2026)

## 🆕 September 2026 — v1.1.73: Woo Tool Upgrades, Queue Bootstrap Fix, Wave F2 + Content Graph Pro

### New and updated documents (September 8, 2026, v1.1.73)

- **[docs/project/plans/v1.1.73-docs-catch-up.md](project/plans/v1.1.73-docs-catch-up.md)** ⭐ **NEW** — v1.1.73 docs & release catch-up plan (PRs #6397–#6449, full PR-description review + housekeeping). (September 8, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.73 highlights + latest updates (Woo tool upgrades, queue bootstrap fix, Wave F2 + content-graph-pro, ~1,568 tools). (September 8, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.73] section with PR-level detail. (September 8, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.73 + changelog entry. (September 8, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.73 entry. (September 8, 2026)

## 🆕 September 2026 — v1.1.72: Woo Price/Qty Tools, Scheduled-Sync Fix, Ecosystem Port Waves

### New and updated documents (September 7, 2026, v1.1.72)

- **[docs/project/plans/v1.1.72-docs-catch-up.md](project/plans/v1.1.72-docs-catch-up.md)** ⭐ **NEW** — v1.1.72 docs & release catch-up plan (PRs #6330–#6388, full PR-description review + housekeeping). (September 7, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.72 highlights + latest updates (Woo tools, sync fix, ecosystem port waves, ~1,568 tools). (September 7, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.72] section with PR-level detail. (September 7, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.72 + changelog entry. (September 7, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.72 entry. (September 7, 2026)

## 🆕 September 2026 — v1.1.71: Rate-Limit Unlock, September Model Catalog, Content Graph 1.0.4, Wave E2 Queue Layer

### New and updated documents (September 5, 2026, v1.1.71)

- **[docs/project/plans/v1.1.71-docs-catch-up.md](project/plans/v1.1.71-docs-catch-up.md)** ⭐ **NEW** — v1.1.71 docs & release catch-up plan (PRs #6314–#6328, full PR-description review + housekeeping). (September 5, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.71 highlights + latest updates (rate-limit unlock, model catalog, Content Graph ecosystem, 54 skills). (September 5, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.71] section with PR-level detail. (September 5, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.71 + changelog entry. (September 5, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.71 entry. (September 5, 2026)

## 🆕 September 2026 — v1.1.70: exec-Disabled Host Hardening + Fifth PHPUnit Repair Wave

### New and updated documents (September 5, 2026, v1.1.70)

- **[docs/project/plans/v1.1.70-docs-catch-up.md](project/plans/v1.1.70-docs-catch-up.md)** ⭐ **NEW** — v1.1.70 docs & release catch-up plan (PRs #6280–#6312, wave-5 review + PR-description audit). (September 5, 2026)
- **[docs/developer/testing-docs/CI-TRIAGE-91006542428.md](../developer/testing-docs/CI-TRIAGE-91006542428.md)** ⭐ **NEW** — full triage of the 2026-09-04 CI run (memory, CPT management, PayHere, Mubert, OpenAI image, composer clusters). (September 4, 2026)
- **[docs/developer/testing-docs/CI-TRIAGE-91771001271.md](../developer/testing-docs/CI-TRIAGE-91771001271.md)** ⭐ **NEW** — full triage of the 2026-09-04 CI run (clusters K1–K16 + fix order). (September 4, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.70 highlights + latest updates (exec hardening, wave-5 fixes, fifth repair wave). (September 5, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.70] section with PR-level detail. (September 5, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.70 + changelog entry. (September 5, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.70 entry. (September 5, 2026)

## 🆕 September 2026 — v1.1.69: Vision Analysis Toolkit, tagDiv Admin Compat, DeepSeek Schema Fix, ZipSlip Guard Revival

### New and updated documents (September 4, 2026, v1.1.69)

- **[docs/project/plans/v1.1.69-docs-catch-up.md](project/plans/v1.1.69-docs-catch-up.md)** ⭐ **NEW** — v1.1.69 docs & release catch-up plan (PRs #6260–#6278). (September 4, 2026)
- **[docs/proposals/vision-analysis-object-counting-tool.md](../proposals/vision-analysis-object-counting-tool.md)** ⭐ **NEW** — Vision Analysis object-counting toolkit research & design (PR #6267; LocateAnything licensing analysis deferred to Phase 3 as BYO endpoint). (September 4, 2026)
- **[docs/toolkits/vision-analysis-toolkit.md](toolkits/vision-analysis-toolkit.md)** ⭐ **NEW** — Vision Analysis toolkit user docs (enable flow, `analyze_image_objects` inputs/modes, annotation, settings). (September 4, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.69 highlights + latest updates (vision toolkit, tagDiv compat, DeepSeek schema fix, ZipSlip revival, fourth repair wave). (September 4, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.69] section with PR-level detail. (September 4, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.69 + changelog entry. (September 4, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.69 entry. (September 4, 2026)

## 🆕 September 2026 — v1.1.68: Pro SPA v2 Shortcode, Hermes Dashboard Fleet Extensions, Stale-Nonce Self-Heal, Docs Hub 0.4.2, Provider Enable Defaults

### New and updated documents (September 3, 2026, v1.1.68)

- **[docs/project/plans/v1.1.68-docs-catch-up.md](project/plans/v1.1.68-docs-catch-up.md)** ⭐ **NEW** — v1.1.68 docs & release catch-up plan (PRs #6223–#6258). (September 3, 2026)
- **[docs/project/proposals/033-pro-spa-v2-shortcode-proposal.md](project/proposals/033-pro-spa-v2-shortcode-proposal.md)** ⭐ **NEW** — Pro SPA v2 front-end shortcode + embedded mode proposal/implementation plan (PR #6256). (September 3, 2026)
- **[docs/developer/integration/hermes-dashboard-extensions-plan.md](developer/integration/hermes-dashboard-extensions-plan.md)** + **[docs/developer/integration/hermes-dashboard-extensions-implementation-plan.md](developer/integration/hermes-dashboard-extensions-implementation-plan.md)** ⭐ **NEW** — Hermes WebUI dashboard extensions plan + implementation plan (PR #6249). (September 3, 2026)
- **[extensions/README.md](../extensions/README.md)** ⭐ **NEW** — Hermes WebUI extension tree overview (fleet control plane, backup-download, external-app-tab, mcp-tool-shortcuts). (September 3, 2026)
- **[docs/reference/api/rest-api.md](reference/api/rest-api.md)** ⭐ **UPDATED** — `/mcp-ai/v1/session/nonce` endpoint (PR #6225). (September 3, 2026)
- **[addons/docs-hub/CHANGELOG.md](../addons/docs-hub/CHANGELOG.md)** ⭐ **UPDATED** — 0.4.2 link/anchor/fixer fixes (PRs #6246/#6253). (September 3, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.68 highlights + latest updates (SPA shortcode, fleet extensions, nonce self-heal, Docs Hub 0.4.2, provider defaults). (September 3, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.68] section with PR-level detail. (September 3, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.68 + changelog entry. (September 3, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.68 entry. (September 3, 2026)

## 🆕 September 2026 — v1.1.67: Content Graph AI Platform v2.0.0 Standalone, Ecosystem Port Wave D + D-UI, Google Workspace Gmail & Drive Read Tools, PHPUnit Repair Campaign Continuation

### New and updated documents (September 2, 2026, v1.1.67)

- **[docs/project/plans/v1.1.67-docs-catch-up.md](project/plans/v1.1.67-docs-catch-up.md)** ⭐ **NEW** — v1.1.67 docs & release catch-up plan (PRs #6114–#6208, incl. #6123, #6142). (September 2, 2026)
- **[docs/project/plans/content-graph-platform-extraction-plan.md](project/plans/content-graph-platform-extraction-plan.md)** ⭐ **NEW** — Content Graph platform extraction completion plan (Waves A–C + Blueprints; supersedes MIGRATION-GAPS). (September 1, 2026)
- **[docs/project/ecosystem-port-tracker.md](project/ecosystem-port-tracker.md)** ⭐ **NEW** — living tracker for the additive Base+Pro → Content Graph ecosystem port (Wave D + D-UI). (September 2, 2026)
- **[docs/project/plans/base-pro-ecosystem-port-plan.md](project/plans/base-pro-ecosystem-port-plan.md)** + **[docs/project/proposals/base-pro-ecosystem-port-gap-analysis.md](project/proposals/base-pro-ecosystem-port-gap-analysis.md)** ⭐ **NEW** — ecosystem port plan + gap analysis. (September 2, 2026)
- **[plugins/nvoos-content-graph-ai-platform/README.md](../plugins/nvoos-content-graph-ai-platform/README.md)** + **[plugins/nvoos-content-graph-ai-platform/MIGRATION-GAPS.md](../plugins/nvoos-content-graph-ai-platform/MIGRATION-GAPS.md)** ⭐ **UPDATED** — platform addon v2.0.0 surface + extraction gaps. (September 1, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.67 entry. (September 2, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.67 highlights + latest updates (platform extraction, ecosystem port, Gmail/Drive tools). (September 2, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.67] section with PR-level detail. (September 2, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.67 + changelog entry. (September 2, 2026)

## 🆕 August 2026 — v1.1.55–v1.1.66: MCP Agent Compatibility, Fleet Operator, Media Worker v2.2.0→v3.2.0, Connection Pooling, Updater Rework, OOS Consolidation, Composio, Worker Crawling, Research Tools, Restricted Users, Conversation Import, Agent Identity Bridging, OKF Bundle Generator, OKF Bundle Management, Vector Store Responses API, Artifact Evolution, Chat Web Workers, Addons Installer, Google Calendar Connection, Composio Account Health, Log Hygiene & Non-Loggable Fields, Vision Timeouts, Full-Crawl4AI Proxy, Reasoning-Model Fixes, Security-Posture Closure, Chat/REST Hardening, PHPUnit Suite Repair Campaign, Test-Suite Repair Skill, Checkout API & Content Graph Paid Checkout

### New and updated documents (August 31, 2026, v1.1.66)

- **[docs/project/plans/v1.1.66-docs-catch-up.md](project/plans/v1.1.66-docs-catch-up.md)** ⭐ **NEW** — v1.1.66 docs & release catch-up plan (PRs #6008, #6009, #6011–#6108, incl. #6063). (August 31, 2026)
- **[.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md](../.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md)** ⭐ **NEW** — PHPUnit test-suite repair & triage skill: Docker commands, CI-log triage, 89 recurring root-cause patterns, cluster-by-cluster PR workflow. (August 31, 2026)
- **[docs/developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md](developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md)** ⭐ **NEW** — standing tracker for the remaining PHPUnit suite fixes. (August 31, 2026)
- **[addons/checkout-api/README.md](../addons/checkout-api/README.md)** + **[addons/checkout-api/CHANGELOG.md](../addons/checkout-api/CHANGELOG.md)** ⭐ **NEW** — Checkout API addon v0.1.0 (vendor-side Stripe checkout/licensing service). (August 31, 2026)
- **[plugins/nvoos-content-graph/docs/commerce-vendor-api.md](../plugins/nvoos-content-graph/docs/commerce-vendor-api.md)** ⭐ **NEW** — vendor-API contract for the Content Graph paid-checkout client. (August 31, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.66 entry. (August 31, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.66 highlights + latest updates (suite repair campaign, new skill, Content Graph AI 1.0.3, Checkout API). (August 31, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.66] section with PR-level detail. (August 31, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.66 + changelog entry. (August 31, 2026)
- **[docs/project/ADDON_INVENTORY.md](project/ADDON_INVENTORY.md)** ⭐ **UPDATED** — Checkout API addon row (addon count 27). (August 31, 2026)

### New and updated documents (August 28, 2026, v1.1.65)

- **[docs/project/plans/v1.1.65-docs-catch-up.md](project/plans/v1.1.65-docs-catch-up.md)** ⭐ **NEW** — v1.1.65 docs & release catch-up plan (PRs #5979–#6006). (August 28, 2026)
- **[docs/operations/security/SECURITY_POSTURE.md](operations/security/SECURITY_POSTURE.md)** ⭐ **UPDATED** — F-AUTHZ-01 / F-AI-01 / F-CMP-04 closed or accepted-with-rationale (in-commit, PR #5981). (August 26, 2026)
- **[docs/project/proposals/031-media-worker-crawl4ai-integration-plan.md](project/proposals/031-media-worker-crawl4ai-integration-plan.md)** ⭐ **UPDATED** — Phase 3 (full-Crawl4AI proxy) implemented; worker-version note reconciled to v3.2.0. (August 28, 2026)
- **[docs/project/proposals/028-media-worker-phase3-proposal.md](project/proposals/028-media-worker-phase3-proposal.md)** ⭐ **UPDATED** — Q5 TEMP_ROOT allowlist shipped; default flip deferred to worker 4.0.0. (August 26, 2026)
- **[docs/reference/tools/tool-reference.md](reference/tools/tool-reference.md)** ⭐ **UPDATED** — header reconciled for v1.1.65 (counts unchanged). (August 28, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.65 highlights + latest updates (reasoning-model fixes, full-crawl proxy, security-posture closure, chat/REST hardening). (August 28, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.65] section with PR-level detail. (August 28, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.65 + changelog entry. (August 28, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.65 entry. (August 28, 2026)

### New and updated documents (August 26, 2026, v1.1.64)

- **[docs/developer/architecture/integrations/google-calendar-connection.md](developer/architecture/integrations/google-calendar-connection.md)** ⭐ **NEW** — Google Calendar connection architecture: the shared `includes/google/` foundation (OAuth service, Calendar v3 client, scope registry, credential resolver, sync + push), both connection surfaces, and the six new Pro google-workspace tools. (August 26, 2026)
- **[docs/reference/google-calendar-api-v3.md](reference/google-calendar-api-v3.md)** ⭐ **NEW** — Google Calendar API v3 reference for the reworked calendar tool surface. (August 26, 2026)
- **[docs/developer/implementation-plan-google-calendar-connection.md](developer/implementation-plan-google-calendar-connection.md)** ⭐ **NEW** — task-level implementation plan for the Google Calendar connection. (August 26, 2026)
- **[docs/reference/tools/tool-reference.md](reference/tools/tool-reference.md)** ⭐ **UPDATED** — Google Calendar tool entries + reference header reconciled for v1.1.64. (August 26, 2026)
- **[docs/project/plans/v1.1.64-docs-catch-up.md](project/plans/v1.1.64-docs-catch-up.md)** ⭐ **NEW** — v1.1.64 docs & release catch-up plan. (August 26, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.64 highlights + latest updates (Google Calendar connection, Composio account health, log hygiene, non-loggable fields, vision timeouts). (August 26, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.64] section with PR-level detail. (August 26, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.64 + changelog entry. (August 26, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.64 entry. (August 26, 2026)

### New and updated documents (August 23, 2026, v1.1.63)

- **[docs/project/proposals/007-artifact-evolution.md](project/proposals/007-artifact-evolution.md)** ⭐ **NEW** — Darwinian artifact evolution proposal (Phases A–G) for skills, prompts & roles: populations, admission gating, shadow A/B deployment, governance. (August 23, 2026)
- **[docs/project/proposals/007-artifact-evolution-implementation-plan.md](project/proposals/007-artifact-evolution-implementation-plan.md)** ⭐ **NEW** — task-level implementation plan for the artifact evolution phases. (August 23, 2026)
- **[docs/project/proposals/032-chat-web-workers-wiring-implementation-plan.md](project/proposals/032-chat-web-workers-wiring-implementation-plan.md)** ⭐ **NEW** — chat storage worker offload plan (with addons/embedded impact assessment). (August 23, 2026)
- **[docs/operations/compliance/EU_AI_ACT_2026.md](operations/compliance/EU_AI_ACT_2026.md)** ⭐ **UPDATED** — new self-evolution governance section mapping the artifact evolution loop to Articles 14/15/72. (August 23, 2026)
- **[docs/developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md](developer/testing-docs/TEST-SUITE-REMAINING-FIXES-PLAN.md)** ⭐ **NEW** — post-sweep remediation plan for the single-process PHPUnit suite. (August 23, 2026)
- **[docs/reference/tools/tool-reference.md](reference/tools/tool-reference.md)** ⭐ **UPDATED** — reference header reconciled for v1.1.63. (August 23, 2026)
- **[docs/project/plans/v1.1.63-docs-catch-up.md](project/plans/v1.1.63-docs-catch-up.md)** ⭐ **NEW** — v1.1.63 docs & release catch-up plan. (August 23, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.63 highlights + latest updates (artifact evolution, Pro addons page, storage worker, DeepSeek fix, test-suite exit traps). (August 23, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.63] section with PR-level detail. (August 23, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.63 + changelog entry. (August 23, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.63 entry. (August 23, 2026)

## 🆕 September 2026 — v1.1.83: Tool Guidance Everywhere, Pro Bootstrap Guard, Telegram Chunking, Upwork & Workflow Delivery

### New and updated documents (September 21, 2026, v1.1.83)

- **[docs/project/plans/v1.1.83-docs-catch-up.md](project/plans/v1.1.83-docs-catch-up.md)** ⭐ **NEW** — v1.1.83 docs & release catch-up plan (PR window #6677–#6723, no tool-count change, stale 1.1.81 ZIP removal, OI-1 groups 19–21 + group 18 extension recorded). (September 21, 2026)
- **[docs/features/tool-description-guidelines.md](features/tool-description-guidelines.md)** ⭐ **NEW** (in-window, #6686) — model-facing tool description engineering guidelines: the guidance interface, the `[Usage: …]` suffix, and the enforced guidance sniff. (September 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.83 highlights + latest updates (TDE sweep, adaptive tool cap + lazy schemas, Pro bootstrap guard, Telegram chunking, Upwork/workflow delivery, Playground permalink fix). (September 21, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.83] section with PR-level detail + the Versioning block; date 2026-09-21. (September 21, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.83 + changelog entry. (September 21, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — version + v1.1.83 recent-updates entry. (September 21, 2026)
- **[docs/project/plans/docs-catch-up-open-items.md](project/plans/docs-catch-up-open-items.md)** ⭐ **UPDATED** — OI-1 groups 19–21 added, group 18 extended, OI-2 label refreshed. (September 21, 2026)

## 🆕 September 2026 — v1.1.82: WordPress Playground Demos, Pro SPA Fixes, Token-Tracking & Delivery Hardening, Docs Hub 0.4.7

### New and updated documents (September 18, 2026, v1.1.82)

- **[docs/user-guides/playground-demo.md](user-guides/playground-demo.md)** ⭐ **NEW** — one-click WordPress Playground demo of the Complete bundle with a local Ollama chat: the link, Ollama prerequisites (`OLLAMA_ORIGINS` per OS incl. the desktop-app relaunch gotcha), what to expect (banner states, chat, Pro SPA page, wp-admin), troubleshooting table, and the local CLI-server fallback. (September 18, 2026)
- **[blueprints/README.md](../blueprints/README.md)** ⭐ **UPDATED** — end-user walkthrough linked from "Trying it". (September 18, 2026)
- **[docs/project/plans/v1.1.82-docs-catch-up.md](project/plans/v1.1.82-docs-catch-up.md)** ⭐ **NEW** — v1.1.82 docs & release catch-up plan (PR window #6645–#6674, no tool-count change, stale 1.1.80 ZIP removal, OI-1 group 17 self-resolution noted). (September 18, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.82 highlights + latest updates (Playground demos, `cron_monitor` + model-store seeding, token-tracking hardening, result-delivery dedupe, skill #59). (September 18, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.82] section with PR-level detail + the Versioning block; date 2026-09-18. (September 18, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.82 + changelog entry. (September 18, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — version + v1.1.82 recent-updates entry. (September 18, 2026)

### New and updated documents (August 22, 2026, v1.1.62)

- **[docs/features/okf-integration.md](features/okf-integration.md)** ⭐ **UPDATED** — OKF bundle management (Phases A–H): bundle lifecycle manager, admin screen, 10-tool surface, Pro skill bridge / enrichment agent / hybrid router, SPA v2 skills drawer + read-only REST surface. (August 22, 2026)
- **[docs/project/plans/OKF-BUNDLE-MANAGEMENT-IMPLEMENTATION-PLAN.md](project/plans/OKF-BUNDLE-MANAGEMENT-IMPLEMENTATION-PLAN.md)** ⭐ **NEW** — OKF Bundle Management implementation plan, Phases A–H with per-phase status, security notes, and migration notes. (August 22, 2026)
- **[docs/reference/tools/tool-reference.md](reference/tools/tool-reference.md)** ⭐ **UPDATED** — 10 OKF tools + 2 Pro knowledge-routing tools (`okf_enrich_site_content`, `route_knowledge_query`); vector store tools on the Responses API. (August 22, 2026)
- **[docs/project/plans/v1.1.62-docs-catch-up.md](project/plans/v1.1.62-docs-catch-up.md)** ⭐ **NEW** — v1.1.62 docs & release catch-up plan. (August 22, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.62 highlights + latest updates (OKF bundle management, SPA v2 drawer, vector store Responses API migration). (August 22, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.62] section with PR-level detail. (August 22, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.62 + changelog entry. (August 22, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.62 entry. (August 22, 2026)

### New and updated documents (August 21, 2026, v1.1.61)

- **[docs/features/memory/chat-client-integration.md](features/memory/chat-client-integration.md)** ⭐ **UPDATED** — agent identity bridging: store-side virtual-key resolution, recall-side alias-bucket merging (`stored_under` / `merged_sources`), drawer chips/toggle/refresh, graceful fallbacks. (August 21, 2026)
- **[docs/features/okf-integration.md](features/okf-integration.md)** ⭐ **UPDATED** — skill-knowledge bundle auto-generation (`WP_MCP_AI_OKF_Skill_Knowledge_Generator`, bootstrap + reinstall triggers). (August 21, 2026)
- **[docs/project/plans/v1.1.61-docs-catch-up.md](project/plans/v1.1.61-docs-catch-up.md)** ⭐ **NEW** — v1.1.61 docs & release catch-up plan. (August 21, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.61 highlights + latest updates (agent identity bridging, OKF bundle generator, undici pin, content-graph review reply + CI checksum fix). (August 21, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.61] section with PR-level detail. (August 21, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.61 + changelog entry; stale "250+ tools" mentions reconciled to 300+. (August 21, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.61 entry. (August 21, 2026)

### New and updated documents (August 21, 2026, v1.1.60)

- **[docs/features/security/user-restrictions.md](features/security/user-restrictions.md)** ⭐ **NEW** — User Restrictions feature reference: restriction registry, admin surfaces (Token Manager panel, Pro Command Center Restrictions tab), REST/AJAX/WP-CLI operations, rate-limit headers, filters, and audit trail. (August 21, 2026)
- **[docs/reference/api/rest-api.md](reference/api/rest-api.md)** ⭐ **UPDATED** — new User restrictions section (`/restrictions`, `/users/{id}/restrictions` routes + IETF rate-limit headers). (August 21, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.60: restricted-user flagging, conversation import, tool schema normalization, WP_Error fatals fix, nvoos-content-graph v1.0.3. (August 21, 2026)

### New and updated documents (August 20, 2026, v1.1.60-dev)

- **[docs/user-guides/conversation-import.md](user-guides/conversation-import.md)** ⭐ **NEW** — Conversation Import user guide: supported formats, admin page / WP-CLI / MCP-tool flows, storage mapping, privacy & retention, optional memory mining. (August 20, 2026)
- **[docs/project/plans/CONVERSATION-IMPORT-CCT-IMPLEMENTATION-PLAN.md](project/plans/CONVERSATION-IMPORT-CCT-IMPLEMENTATION-PLAN.md)** ⭐ **NEW** — Conversation Import to CCT implementation plan (Phases 1–4 implemented: adapters, async queue, admin UI, privacy, deletion, media sideload, memory mining). (August 20, 2026)
- **[docs/reference/tools/tool-reference.md](reference/tools/tool-reference.md)** ⭐ **UPDATED** — new Conversation import section covering `conversation_import_detect` / `_run` / `_status` / `_delete`. (August 20, 2026)
- **[includes/conversation-import/README.md](../includes/conversation-import/README.md)** ⭐ **NEW** — folder context for the conversation import pipeline (public surface, neighbors, tests). (August 20, 2026)

### New and updated documents (December 21, 2026)

- **[docs/features/robotics-math.md](features/robotics-math.md)** ⭐ **NEW** — Robotics Mathematics Pro Toolkit (Proposal 220): 18 deterministic `robo_math_*` tools across geometry/rotations, kinematics, sensing, planning/control and RL evaluation, a deterministic SVG plot, REP 103 conventions, per-result `diagnostics`, and a 20-fixture oracle catalog. (December 21, 2026)
- **[docs/project/proposals/220-robotics-mathematics-pro-toolkit-proposal.md](project/proposals/220-robotics-mathematics-pro-toolkit-proposal.md)** + **[-research.md](project/proposals/220-robotics-mathematics-pro-toolkit-research.md)** + **[-implementation-plan.md](project/proposals/220-robotics-mathematics-pro-toolkit-implementation-plan.md)** ⭐ **NEW** — Proposal, research ledger and implementation plan for the Robotics Mathematics toolkit (18 `robo_math_*` tools, toggle `enable_robotics_math_toolkit`). (December 21, 2026)
- **[addons/pro/includes/tools/robotics-math/TOOL_INDEX.md](../addons/pro/includes/tools/robotics-math/TOOL_INDEX.md)** + **[README.md](../addons/pro/includes/tools/robotics-math/README.md)** ⭐ **NEW** — Toolkit folder docs: tool index by family, public surface, conventions, tests. (December 21, 2026)

### New and updated documents (December 17, 2026)

- **[docs/features/robotics-training.md](features/robotics-training.md)** + **[docs/features/robot-companion.md](features/robot-companion.md)** ⭐ **NEW** — Robotics Training Pro Toolkit (Proposal 210): Team Academy curriculum/checkoff/session surfaces and the off-robot read-only Robot Companion with FRC 2026 rules citations and the gated B4a/B4b sketch. (December 17, 2026)
- **[docs/project/proposals/210-robotics-training-pro-toolkit-proposal.md](project/proposals/210-robotics-training-pro-toolkit-proposal.md)** ⭐ **NEW** — Proposal, research ledger and implementation plan for the Robotics Training toolkit (24 `robotics_*` tools). (December 16, 2026)
- **[docs/project/proposals/211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md](project/proposals/211-flowhub-order-ahead-and-kaya-delivery-compliance-proposal.md)** ⭐ **NEW** — Proposal, research, implementation plan, CLA submission pack, operations runbook and Flowhub MCP discovery prep for Order Ahead. (December 16, 2026)
- **[docs/project/proposals/209-acp-durable-session-persistence-proposal.md](project/proposals/209-acp-durable-session-persistence-proposal.md)** ⭐ **NEW** — Durable ACP session persistence and transcript projection (Proposal 209). (December 15, 2026)
- **[docs/features/tools/graphic-editor-plus-tool.md](features/tools/graphic-editor-plus-tool.md)** ⭐ **UPDATED** — `add_logo` vision-aware placement, safe-zone insets, duplicate-logo guard and result fields. (December 17, 2026)
- **[docs/features/acp-server.md](features/acp-server.md)** + **[docs/project/ACP_INTEGRATION.md](project/ACP_INTEGRATION.md)** ⭐ **UPDATED** — Durable ACP sessions (`mcp_ai_acp_sessions`), transcript projection, reconcile CLI/cron and privacy coverage. (December 15, 2026)
- **[docs/operations/deployment/velocity-persistent-storage.md](operations/deployment/velocity-persistent-storage.md)** ⭐ **NEW** — Velocity persistent storage folders: assessment table and per-app action matrix. (December 17, 2026)

### New and updated documents (December 14, 2026)

- **[docs/project/proposals/207-tailscale-remote-agent-access-proposal.md](project/proposals/207-tailscale-remote-agent-access-proposal.md)** ⭐ **NEW** — Tailscale remote access for coding agents (T3 Code): decision record, topologies, two-lock security model, managed policy, threat model, verification matrix, phases. (December 14, 2026)
- **[docs/project/proposals/207-tailscale-remote-agent-access-research.md](project/proposals/207-tailscale-remote-agent-access-research.md)** ⭐ **NEW** — Research ledger: T3, Tailscale Serve/ACLs/tags, MCP direction, standards mapping, 28-source ledger, evidence labels. (December 14, 2026)
- **[docs/operations/agent-host/coding-agent-mcp-tools.md](operations/agent-host/coding-agent-mcp-tools.md)** ⭐ **NEW** — Coding-agent MCP runbook: assistant vs external-operator credentials, Claude Code and Codex configuration, verification matrix, rotation, troubleshooting. (December 14, 2026)
- **[docs/project/proposals/024-hermes-agent-fleet-operator-implementation-plan.md](project/proposals/024-hermes-agent-fleet-operator-implementation-plan.md)** ⭐ **UPDATED** — Reconciliation (2026-12-14): maps each original problem to shipped `addons/fleet-operator` code and lists the remaining gaps. (December 14, 2026)
- **[addons/fleet-operator/README.md](../addons/fleet-operator/README.md)** ⭐ **UPDATED** — Client config generation for Claude Code (`.mcp.json`, native HTTP) and Codex (`config.toml`), selectable with `--format`. (December 14, 2026)
- **[docs/features/acp-server.md](features/acp-server.md)** + **[docs/developer/acp-bridge-contract.md](developer/acp-bridge-contract.md)** ⭐ **UPDATED** — ACP v1 bridge endpoints, authentication, SSE prompt turns, capability truth and adapter configuration; ACP core moved into `lib/core` with WordPress/Laravel parity. (December 14, 2026)
- **[packages/nvoos-acp/README.md](../packages/nvoos-acp/README.md)** ⭐ **NEW** — `@nvdigitalsolutions/nvoos-acp` 0.1.0 MIT stdio adapter (registry id `nv-oos`): setup, `--check`, environment precedence, CLI reference. (December 14, 2026)
- **[docs/project/proposals/208-acp-registry-agent-and-dual-host-proposal.md](project/proposals/208-acp-registry-agent-and-dual-host-proposal.md)** ⭐ **NEW** — ACP registry agent and dual-host implementation plan + research ledger. (December 14, 2026)
- **[docs/project/proposals/206-mcp-gateway-tailscale-aperture-integration-proposal.md](project/proposals/206-mcp-gateway-tailscale-aperture-integration-proposal.md)** + **[docs/operations/deployment/mcp-gateway-tailscale-aperture-setup.md](operations/deployment/mcp-gateway-tailscale-aperture-setup.md)** ⭐ **NEW** — Private-plane proposal, research and Aperture pilot runbook; [owner cutover checklist](operations/deployment/mcp-gateway-owner-cutover-checklist.md) and [examples/cloudflare-access-worker](../examples/cloudflare-access-worker/README.md). (December 14, 2026)

### New and updated documents (August 19, 2026, v1.1.59)

- **[docs/project/proposals/031-media-worker-crawl4ai-integration-plan.md](project/proposals/031-media-worker-crawl4ai-integration-plan.md)** ⭐ **NEW** — Media Worker crawling & Crawl4AI facade plan (Phases 1–2 implemented, worker v3.2.0). (August 18, 2026)
- **[docs/developer/implementation-plan-research-tools-multi-provider.md](developer/implementation-plan-research-tools-multi-provider.md)** ⭐ **NEW** — Research tools multi-provider hardening implementation plan. (August 18, 2026)
- **[docs/reference/tools/tool-reference.md](reference/tools/tool-reference.md)** ⭐ **UPDATED** — `list_terms` / `list_taxonomies` entries, multi-provider `semantic_content_search` + hardened `deep_research` descriptions, count header reconciled. (August 19, 2026)
- **[addons/media-worker/README.md](../addons/media-worker/README.md)** ⭐ **UPDATED** — `/api/crawl/*` + `/api/crawl4ai/*` endpoints, two-tier extraction, LLM extract, v3.2.0. (August 19, 2026)
- **[docs/features/TOOLKIT_MEMORY_TRACKING.md](features/TOOLKIT_MEMORY_TRACKING.md)** + **[docs/admin-guides/ui-mockup-toolkit-memory.md](admin-guides/ui-mockup-toolkit-memory.md)** ⭐ **UPDATED** — toolkit memory estimate accounts for the worker sidecar. (August 18, 2026)
- **[addons/docs-hub/CHANGELOG.md](../addons/docs-hub/CHANGELOG.md)** ⭐ **UPDATED** — 0.4.1: plugin-update rebuild trigger, version-mismatch guard, broken-link/suggestion fixes. (August 19, 2026)
- **[addons/docs-hub/README.md](../addons/docs-hub/README.md)** ⭐ **UPDATED** — rebuild triggers and link-suggestion behavior. (August 19, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.59 highlights (worker crawling + Crawl4AI facade, research-tools hardening, Docs Hub + tool-registration fixes). (August 19, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.59] section with PR-level detail (PRs #5892–#5895). (August 19, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.59 entry. (August 19, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.59 + changelog entry; header tool count reconciled (300+). (August 19, 2026)

### New and updated documents (August 18, 2026, v1.1.58)

- **[docs/features/integrations/composio-connect.md](features/integrations/composio-connect.md)** ⭐ **NEW** — Composio Connect integration guide: OAuth linking, webhooks, triggers, tool reference. (August 18, 2026)
- **[docs/toolkits/composio-connect.md](toolkits/composio-connect.md)** ⭐ **NEW** — Composio Connect toolkit reference (6 beta tools). (August 18, 2026)
- **[docs/project/proposals/030-composio-connect-integration-proposal.md](project/proposals/030-composio-connect-integration-proposal.md)** ⭐ **NEW** — Composio Connect proposal + implementation plan. (August 18, 2026)
- **[docs/project/proposals/029-oos-orchestration-runtime-consolidation-implementation-plan.md](project/proposals/029-oos-orchestration-runtime-consolidation-implementation-plan.md)** ⭐ **NEW** — OOS runtime consolidation Phases 0–5.8 implementation plan. (August 18, 2026)
- **[.context/oos-engine.md](../.context/oos-engine.md)** ⭐ **NEW** — OOS engine agent context (shadow runner, canary routing, session log, composition). (August 18, 2026)
- **[docs/history/2026/fixes/security-center-wp-api-request-fix.md](history/2026/fixes/security-center-wp-api-request-fix.md)** ⭐ **NEW** — PR #5887 fix details. (August 18, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.58 highlights (Composio, OOS consolidation, Content Graph rename, 2 fixes). (August 18, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — new [1.1.58] section with PR-level detail (PRs #5881, #5887–#5890). (August 18, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.58 entry. (August 18, 2026)
- **[readme.txt](../readme.txt)** ⭐ **UPDATED** — Stable tag 1.1.58 + changelog entry; header provider/tool counts reconciled. (August 18, 2026)

### New and updated documents (August 15, 2026, v1.1.57)

- **[docs/features/plugin-updater.md](features/plugin-updater.md)** ⭐ **UPDATED** — v1.1.57 rework: base-only update flow, copy-in-place install with backup/rollback (Plugin_Upgrader removed), Pro version from plugin header, new Base Version admin panel. (August 15, 2026)
- **[docs/history/2026/fixes/base-update-path-fix.md](history/2026/fixes/base-update-path-fix.md)** ⭐ **NEW** — Fix details: base update path, in-place install, Pro version drift. (August 15, 2026)
- **[docs/history/2026/fixes/service-status-provider-detection-fix.md](history/2026/fixes/service-status-provider-detection-fix.md)** ⭐ **NEW** — Fix details: Service Status provider detection via `WP_MCP_AI_Credential_Resolver`. (August 15, 2026)
- **[addons/fleet-operator/.context/](../addons/fleet-operator/.context/README.md)** ⭐ **NEW** — Addon-level agent context tree (18 files, 6 operator roles) for Fleet Operator workflows. (August 15, 2026)
- **[AGENTS.md](../AGENTS.md)** ⭐ **UPDATED** — Hermes Console row (async chat), addon-level context-tree registration, v1.12. (August 15, 2026)
- **[docs/operations/fleet/hermes-operator-setup.md](operations/fleet/hermes-operator-setup.md)** ⭐ **UPDATED** — §7 Hermes WebUI server: async submit/poll chat. (August 15, 2026)
- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.57 highlights (updater rework, Hermes async chat, Service Status provider detection, fleet-operator context tree). (August 15, 2026)
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.57 with full PR-level detail (PRs #5868–#5874). (August 15, 2026)
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.57 entry. (August 15, 2026)

### New and updated documents (August 16–17, 2026 — post-1.1.57 fixes)

- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — post-release fixes PRs #5878–#5884 documented under [1.1.57]. (August 17, 2026)
- **[.context/rest-api.md](../.context/rest-api.md)** ⭐ **UPDATED** — direct `tools/call` synchronous dispatch (agentic-loop semantics) and `prompts/list`/`prompts/get` assistant scoping. (August 17, 2026)
- **[.context/security-checklist.md](../.context/security-checklist.md)** ⭐ **UPDATED** — v1.1.57 note: MCP prompt scoping + media-worker Dependabot GHSA fixes. (August 17, 2026)
- **[bin/README.md](../bin/README.md)** ⭐ **UPDATED** — new Queue Worker section (`queue-worker.php` flags, wp-load ordering, empty-queue guard). (August 17, 2026)
- **[docs/operations/queue-worker-systemd.md](operations/queue-worker-systemd.md)** ⭐ **NEW** — systemd unit example for self-hosted queue workers. (August 17, 2026)
- **[docs/history/2026/fixes/attention-routing-truncation-fix.md](history/2026/fixes/attention-routing-truncation-fix.md)** ⭐ **NEW** — PR #5879 fix details. (August 17, 2026)
- **[docs/history/2026/fixes/mcp-prompts-assistant-scoping-fix.md](history/2026/fixes/mcp-prompts-assistant-scoping-fix.md)** ⭐ **NEW** — PR #5880 fix details. (August 17, 2026)
- **[docs/history/2026/fixes/queue-worker-cli-and-empty-queue-fixes.md](history/2026/fixes/queue-worker-cli-and-empty-queue-fixes.md)** ⭐ **NEW** — PRs #5882/#5883 fix details. (August 17, 2026)
- **[docs/history/2026/fixes/mcp-tools-call-sync-dispatch-fix.md](history/2026/fixes/mcp-tools-call-sync-dispatch-fix.md)** ⭐ **NEW** — PR #5884 fix details. (August 17, 2026)

### New and updated documents (August 14, 2026, v1.1.56)

- Media Worker multi-tenancy & scale docs (026/027/028 proposals, k6 load-test kit, probe-wordpress.php) are listed under [New Media Worker Docs](#new-media-worker-docs) below.

### New and updated documents (August 13, 2026, v1.1.55)

#### New MCP & Transport Docs

- **[docs/developer/implementation-plan-mcp-agent-compat.md](developer/implementation-plan-mcp-agent-compat.md)** ⭐ **NEW** — MCP agent compatibility & tool reliability: HTTP 200 JSON-RPC errors, tool rate limiter settings, raw credential headers, bounded async polling. (August 13, 2026)
- **[docs/developer/legacy-sse-transport-plan.md](developer/legacy-sse-transport-plan.md)** ⭐ **NEW** — Legacy MCP HTTP+SSE transport plan with credential-bound session store. (August 13, 2026)

#### New Fleet Operator Docs

- **[addons/fleet-operator/README.md](../addons/fleet-operator/README.md)** ⭐ **NEW** — Hermes Fleet Operator addon README: scoped `op_` credentials, admin page, WP-CLI, config generator, skills pack. (August 13, 2026)
- **[docs/operations/fleet/hermes-operator-setup.md](operations/fleet/hermes-operator-setup.md)** ⭐ **NEW** — Hermes Fleet Operator setup runbook. (August 13, 2026)

#### New Media Worker Docs

- **[docs/operations/deployment/media-worker-velocity-setup.md](operations/deployment/media-worker-velocity-setup.md)** ⭐ **NEW** — Media Worker Cloudways Velocity cloud deployment guide. (August 12, 2026)
- **[docs/project/proposals/025-media-worker-cloud-deployment-security-implementation-plan.md](project/proposals/025-media-worker-cloud-deployment-security-implementation-plan.md)** ⭐ **NEW** — Media Worker cloud deployment & security hardening implementation plan (v2.2.0). (August 12, 2026)
- **[docs/project/proposals/026-media-worker-multi-tenancy-sidecar-proposal.md](project/proposals/026-media-worker-multi-tenancy-sidecar-proposal.md)** ⭐ **NEW** — Media Worker multi-tenancy sidecar proposal (Phase 1, merged). (August 13, 2026)
- **[docs/project/proposals/027-media-worker-multi-tenancy-phase2-spec.md](project/proposals/027-media-worker-multi-tenancy-phase2-spec.md)** ⭐ **NEW** — Media Worker Phase 2 spec: per-site provider keys and scale guide (implemented, PR #5868). (August 13, 2026)
- **[docs/project/proposals/028-media-worker-phase3-proposal.md](project/proposals/028-media-worker-phase3-proposal.md)** ⭐ **NEW** — Media Worker Phase 3 proposal: scale without breaking changes (W1–W7 implemented 2026-08-14, worker v3.0.0). (August 14, 2026)
- **[addons/media-worker/bin/load-test/README.md](../addons/media-worker/bin/load-test/README.md)** ⭐ **NEW** — k6 load-test kit for shared workers with split decision table. (August 14, 2026)
- **[addons/media-worker/bin/probe-wordpress.php](../addons/media-worker/bin/probe-wordpress.php)** ⭐ **NEW** — WordPress-side connectivity probe for worker routing decisions. (August 14, 2026)

#### New Proposals

- 023: Database Connection Pooling Stance (proposal + implementation plan, 1,484 lines) — RabbitMQ gating, atomic concurrency slots, PDO persistence, Site Health. (August 12, 2026)
- 024: Hermes Agent Fleet Operator implementation plan (325 lines). (August 13, 2026)
- 025: Media Worker cloud deployment & security implementation plan (359 lines). (August 12, 2026)
- 026: Media Worker multi-tenancy sidecar proposal (Phase 1). (August 13, 2026)
- 027: Media Worker Phase 2 spec — per-site provider keys and scale guide (implemented). (August 13, 2026)
- 028: Media Worker Phase 3 proposal — scale without breaking changes (implemented). (August 14, 2026)

#### Updated Core Docs

- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.55 highlights, addon list reconciliation (26 addons, ghost entries removed), MCP transports & rate limiting, skill counts (74 base + 41 Pro bundled; 51 coding-time).
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.55 with full PR-level detail (PRs #5855–#5859).
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.55 entry.
- **[docs/project/ADDON_INVENTORY.md](project/ADDON_INVENTORY.md)** ⭐ **UPDATED** — Fleet Operator added (#21), Media Worker bumped to 2.2.0, ghost AI Platform entry removed.
- **[docs/project/FOR_REVIEWERS.md](project/FOR_REVIEWERS.md)** ⭐ **UPDATED** — version 1.1.55, addon count, Fleet Operator + Media Worker v2.2.0.
- **[.context/rest-api.md](../.context/rest-api.md)** ⭐ **UPDATED** — MCP transports, error semantics, rate limiting (v1.1.55).

---

## 🆕 August 2026 — Media Worker Sidecar, Backup & Restore, Plugin Updater, Abilities API, Self-Hosted OCR, SGI Transparency, Embedded v0.2.0, Documentation Audit

### New and updated documents (August 1–12, 2026, v1.1.43–v1.1.53)

#### New Feature Reference Docs (9 docs)

- **[docs/features/paper-store.md](features/paper-store.md)** ⭐ **NEW** — Paper Store: collections, 8 CRUD tools, REST API, remote site support, discovery tool. (August 11, 2026)
- **[docs/features/remote-sites.md](features/remote-sites.md)** ⭐ **NEW** — Remote Sites & Connections: connection management, CPT auto-discovery, remote operations. (August 11, 2026)
- **[docs/reference/mcp-protocol-version-negotiation.md](reference/mcp-protocol-version-negotiation.md)** ⭐ **NEW** — MCP Protocol Version Negotiation: client compatibility, supported versions, implementation. (August 11, 2026)
- **[docs/features/backup-restore.md](features/backup-restore.md)** ⭐ **NEW** — Comprehensive Backup & Restore with 11 modular export providers. (August 11, 2026)
- **[docs/features/plugin-updater.md](features/plugin-updater.md)** ⭐ **NEW** — GitHub-based plugin updater, base-to-complete upgrade, Pro support, rollback. (August 11, 2026)
- **[docs/features/abilities-api.md](features/abilities-api.md)** ⭐ **NEW** — Abilities API: registration, discovery, 5 categories (41 abilities), MCP bridge. (August 11, 2026)
- **[docs/features/self-hosted-ocr.md](features/self-hosted-ocr.md)** ⭐ **NEW** — Self-hosted OCR: Unlimited-OCR + DeepSeek-OCR, vLLM config, Pro tools. (August 11, 2026)
- **[docs/features/sgi-transparency-compliance.md](features/sgi-transparency-compliance.md)** ⭐ **NEW** — SGI Transparency & Compliance: AI transparency, SGI framework, chat UI. (August 11, 2026)
- **[docs/features/embedded-addon-v020.md](features/embedded-addon-v020.md)** ⭐ **NEW** — Embedded Addon v0.2.0: voice tools, OpenMed, MCP abilities, OCR backend. (August 11, 2026)

#### New Addon & Deployment Docs

- **[addons/media-worker/README.md](../addons/media-worker/README.md)** ⭐ **NEW** — Media Worker sidecar README. (August 10, 2026)
- **[docs/operations/deployment/media-worker-docker-setup.md](operations/deployment/media-worker-docker-setup.md)** ⭐ **NEW** — Media Worker Docker setup guide. (August 10, 2026)
- **[addons/embedded/README.md](../addons/embedded/README.md)** ⭐ **NEW** — Embedded addon v0.2.0 top-level README. (August 5, 2026)

#### New Reference Docs

- **[docs/reference/mcp-protocol-version-negotiation.md](reference/mcp-protocol-version-negotiation.md)** ⭐ **NEW** — MCP protocol version negotiation: client compatibility matrix, supported versions. (August 11, 2026)
- **[docs/reference/orchestration/orchestration-harness-reference.md](reference/orchestration/orchestration-harness-reference.md)** ⭐ **NEW** — Orchestration & Harness Layer Reference: all layers A–J, OWASP coverage, EU AI Act mapping. (August 11, 2026)
- **[docs/reference/abilities-registry.md](reference/abilities-registry.md)** ⭐ **NEW** — Auto-generated catalog of 41 WordPress Abilities. (August 6, 2026)
- **[includes/abilities/README.md](../includes/abilities/README.md)** ⭐ **NEW** — Abilities API framework README. (August 6, 2026)

#### New Proposals (16 proposals)

- 016: Security Architecture Hardening (code review + implementation plan)
- 017: Polling/Queue/Load Balancing Hardening + SGI Transparency Compliance (3 docs)
- 018: Self-Hosted OCR Integration (proposal + implementation plan)
- 019: Abilities API Selective Adoption (proposal + plan + appendix)
- 020: Comprehensive Backup & Restore (proposal + implementation plan)
- Embedded Addon Enhancement + Implementation plans (2 docs)
- Media Worker Sidecar proposal + Sidecar Expansion plan (2 docs)
- Multi-Site Gateway plan (1,429 lines — hub-and-spoke federation for v1.5.0+)

Full listing in `docs/project/proposals/` and `docs/project/plans/` — 18 new proposal/plan documents.

#### Updated Core Docs

- **[README.md](../README.md)** ⭐ **UPDATED** — v1.1.43–v1.1.52 sections, Design System preset, Paper Store remote, integrity check, MCP negotiation.
- **[CHANGELOG.md](../CHANGELOG.md)** ⭐ **UPDATED** — v1.1.43–v1.1.52 with full PR-level detail.
- **[docs/QUICK_REFERENCE.md](QUICK_REFERENCE.md)** ⭐ **UPDATED** — v1.1.43–v1.1.52 entries.
- **[docs/features/tool-presets-system.md](features/tool-presets-system.md)** ⭐ **UPDATED** — Design System preset (72 tools, 13 categories).
- **[docs/features/plugin-updater.md](features/plugin-updater.md)** ⭐ **UPDATED** — Post-install integrity check section.
- **[docs/project/FOR_REVIEWERS.md](project/FOR_REVIEWERS.md)** ⭐ **UPDATED** — Addon count (24→27), Embedded v0.2.0, Media Worker.
- **[docs/project/ADDON_INVENTORY.md](project/ADDON_INVENTORY.md)** ⭐ **UPDATED** — Media Worker as #27, Embedded version bumped.
- **[MAINTAINER_MAP.md](../MAINTAINER_MAP.md)** ⭐ **UPDATED** — v1.1.52.
- **[.bmad/agents/*.yaml](../.bmad/agents/)** ⭐ **UPDATED** — Editing conventions for developer + QA agents.
- **[docs/developer/architecture/ARCHITECTURE.md](developer/architecture/ARCHITECTURE.md)** ⭐ **UPDATED** — Refreshed.
- **[docs/operations/security/SECURITY_POSTURE.md](operations/security/SECURITY_POSTURE.md)** ⭐ **UPDATED** — v1.1.43–v1.1.50 hardening.

---

## 🆕 Latest Updates - January 2026 ⭐ **LATEST UPDATES**

### WordPress.org Plugin Check Review Complete (January 31, 2026) ✅ **LATEST** ⭐

**NEW:** Comprehensive WordPress.org Plugin Check review completed - **READY FOR SUBMISSION**

- **[WORDPRESS_ORG_PLUGIN_CHECK_REPORT.md](operations/compliance/WORDPRESS_ORG_PLUGIN_CHECK_REPORT.md)** ⭐ **NEW (Jan 31)**
  - Complete compliance audit against WordPress.org plugin directory requirements
  - **Overall Status: ✅ COMPLIANT - Ready for WordPress.org submission**
  - Documentation & Metadata: ✅ PASS (readme.txt, headers, licensing)
  - Code Quality & Security: ✅ PASS (text domain, security practices, file protection)
  - WordPress.org Requirements: ✅ PASS (external services disclosure, GPL licensing, no phone-home)
  - Best Practices: ✅ PASS (activation hooks, database operations, enqueuing)
  - Vendor Dependencies: ✅ PASS with justification (all GPL-compatible)
  - Multisite Support: ✅ PASS (network activation, per-site settings)
  - **Key Findings:**
    - All translation functions use correct text domain 'mcp-ai-wpoos'
    - 16 external services comprehensively documented
    - Patent notice with GPL protection commitment
    - No security concerns or obfuscated code
    - Proper WordPress API usage throughout
    - Comprehensive privacy policy section
  - **Recommendation:** Plugin can be submitted to WordPress.org plugin directory with confidence

- **[WORDPRESS_ORG_SUBMISSION_CHECKLIST.md](operations/compliance/WORDPRESS_ORG_SUBMISSION_CHECKLIST.md)** ⭐ **NEW (Jan 31)**
  - Complete submission checklist and process guide
  - Pre-submission requirements verification (all ✅ complete)
  - Step-by-step submission process
  - SVN setup and initial commit instructions
  - Build instructions for WordPress.org ZIP
  - Post-submission tasks and timeline
  - Expected review questions and answers
  - Success metrics and monitoring
  - Related documentation links

### WordPress Integration Enhancement Proposal (January 28, 2026) 🔧 ⭐

**NEW:** Comprehensive WordPress integration gap analysis and enhancement proposal:

- **[WORDPRESS_INTEGRATION_ENHANCEMENT_PROPOSAL.md](project/proposals/WORDPRESS_INTEGRATION_ENHANCEMENT_PROPOSAL.md)** ⭐ **NEW (Jan 28)**
  - Complete technical specification for 24 WordPress integration improvements
  - Current state: 82/100 → Target: 95/100 integration score
  - **Critical gaps identified:** 82 output escaping issues, 97 enqueue violations
  - 4-phase implementation roadmap (6-7 weeks)
  - Phase 1: WordPress.org compliance (100% approval)
  - Phase 2: Core features (Site Health, Blocks, Privacy API, WP-CLI, Widgets)
  - Phase 3: Developer experience (Taxonomies, Multisite)
  - Phase 4: Testing & documentation
  - Complete code examples and acceptance criteria
  - Risk assessment and resource requirements

- **[WORDPRESS_INTEGRATION_GAPS_EXECUTIVE_SUMMARY.md](history/2026/implementations/WORDPRESS_INTEGRATION_GAPS_EXECUTIVE_SUMMARY.md)** ⭐ **NEW (Jan 28)**
  - Executive overview for decision makers
  - Business impact and ROI analysis
  - Quick wins: Site Health (6-8h), Privacy API (1d), Dashboard widgets (1-2d)
  - Visual progress indicators and score breakdown
  - Timeline and resource requirements
  - Decision framework for stakeholders

- **[WORDPRESS_INTEGRATION_IMPLEMENTATION_CHECKLIST.md](history/2026/implementations/WORDPRESS_INTEGRATION_IMPLEMENTATION_CHECKLIST.md)** ⭐ **NEW (Jan 28)**
  - Step-by-step developer implementation guide
  - Phase-by-phase checklist with testing requirements
  - Code examples and testing commands
  - Success metrics and validation checklist
  - Known issues and gotchas
  - Support resources and references

**Key Findings:**
- 🔴 **WordPress.org Status:** 82% compliant (14/17 requirements met)
- 🔴 **Critical Security:** 82 unescaped output statements across 35+ files
- 🟡 **Standards Violation:** 97 direct script/style tags need enqueue compliance
- ✅ **Quick Wins Available:** 4-5 high-impact improvements (1-2 days each)
- 📊 **Target Improvement:** +13 points overall integration score

**Expected Benefits:**
- ✅ 100% WordPress.org compliance (submission approved)
- ✅ Enhanced security with complete output escaping
- ✅ Better UX with native WordPress patterns (Blocks, Site Health, Widgets)
- ✅ GDPR compliance via Privacy API
- ✅ Professional monitoring via Site Health integration
- ✅ Expanded WP-CLI (1 → 15+ commands)
- ✅ Enterprise-ready multisite improvements

---

### Documentation Organization & Proposals Consolidation (January 28, 2026) 📁 ⭐

**NEW:** Major reorganization of root documentation files and proposals directory:

- **Root Documentation Files Organized:**
  - ✅ **WPCODE_QUICK_START.md** → `docs/guides/developer/wpcode-snippet-activation-tracking-quick-start.md`
  - ✅ **GMAIL_OAUTH_FIX_SUMMARY.md** → Consolidated with `docs/fixes/gmail-oauth-fix-summary.md` (added Jan 27 Google API Client library fix)

- **Proposals Directory Consolidated (37 files → 37 files with 5 consolidated master documents):**
  - **[proposals/README.md](project/proposals/README.md)** ⭐ **NEW** - Comprehensive index and organization
  - **[DEEPSEEK-V4-STATUS-AND-ROADMAP.md](project/proposals/DEEPSEEK-V4-STATUS-AND-ROADMAP.md)** ⭐ **NEW** - Consolidates 8 DeepSeek files into single status document
  - **[WEBLLM-ROADMAP-AND-STATUS.md](project/proposals/WEBLLM-ROADMAP-AND-STATUS.md)** ⭐ **NEW** - Consolidates 5 WebLLM files
  - **[PLAYWRIGHT-WEB-BROWSER-PRO-TOOL-STATUS.md](project/proposals/PLAYWRIGHT-WEB-BROWSER-PRO-TOOL-STATUS.md)** ⭐ **NEW** - Consolidates 3 Playwright files
  - **[BITWARDEN-VAULTWARDEN-INTEGRATION-PROPOSAL.md](project/proposals/BITWARDEN-VAULTWARDEN-INTEGRATION-PROPOSAL.md)** ⭐ **NEW** - Consolidates 3 Bitwarden files
  - **[RALPH-WIGGUM-CCT-ORCHESTRATION.md](project/proposals/RALPH-WIGGUM-CCT-ORCHESTRATION.md)** ⭐ **NEW** - Consolidates 4 Ralph/CCT files

**Key Improvements:**
- 📊 Clear status tracking (✅ Implemented, ⏳ Active, 🔮 Pending, 📚 Reference)
- 🎯 Consolidated status documents as primary references
- 📁 Better organization by feature area and priority
- 🔗 Improved cross-referencing between related documents
- ⏱️ Implementation timeline and decision framework

**Proposals Status Overview:**
- **Implemented:** Playwright Web Browser, WebLLM Phases 1-3, DeepSeek V4 (85-90%)
- **Active:** DeepSeek V4 completion (13-17h), Ralph Wiggum (80-120h)
- **Pending:** Bitwarden/Vaultwarden, WebLLM Phases 4-8
- **Reference:** Size reduction, NPM packages, CLI integration

---

### Web Browser Pro Tool Proposal (January 9, 2026) 🌐 **NEW PROPOSAL** ⭐

**NEW:** Evaluation and decision to create Playwright-based browser automation Pro tool:

- **[PLAYWRIGHT_INTEGRATION_EVALUATION.md](project/proposals/PLAYWRIGHT_INTEGRATION_EVALUATION.md)** ⭐ **NEW (Jan 9)**
  - Full technical evaluation of Playwright integration options
  - Analysis: Enhance web_search vs Create new Pro tool
  - **Decision: Create new Pro tool `web_browser`**
  - Architecture design (external Playwright service)
  - Security considerations and mitigations
  - 8-week implementation roadmap
  - Complete capability flags and parameter schema

- **[WEB_BROWSER_PRO_TOOL_SUMMARY.md](project/proposals/WEB_BROWSER_PRO_TOOL_SUMMARY.md)** ⭐ **NEW (Jan 9)**
  - Executive decision summary for stakeholders
  - **Key rationale: Base version size management** (118 tools, 17MB)
  - Playwright would add ~200MB dependencies (10x increase)
  - Pro tool justification: Resource-intensive, advanced features
  - Clear use case comparison: web_search vs web_browser
  - Implementation plan and success metrics

**Decision Factors:**
- ⚠️ Base version already large (118 tools, 17MB includes)
- Browser automation requires 200-500MB RAM per instance
- Advanced use cases justify Pro tier pricing
- External service architecture (proven with Crawl4AI)

### Complete Code Review & Gap Analysis (January 8, 2026) 🔍 **LATEST** ⭐

**NEW:** Comprehensive code review and plugin gap analysis - **Grade: A- (93/100)**

- **[audit/2026-04/](project/audits/2026-04/README.md)** ⭐ **NEW (Apr 26)** — Complete security & compliance code review of base plugin + all addons. 0 Critical, 5 High, 14 Medium findings; full inventory, findings register, remediation roadmap, WP.org submission checklist.
- **[CODE_REVIEW_2026-02-06.md](history/2026/CODE_REVIEW_2026-02-06.md)** ⭐ **PREVIOUS (Feb 6)** - Complete security code review. Grade A (95/100). All critical vulnerabilities fixed!
- **[CODE_REVIEW_AND_GAP_ANALYSIS_2026-01-08.md](project/code-reviews/CODE_REVIEW_AND_GAP_ANALYSIS_2026-01-08.md)** ⭐ **PREVIOUS (Jan 8)** - Comprehensive audit. Grade A- (93/100). Production ready.
  - Complete codebase audit covering code quality, security, features, documentation
  - **Production Ready Status: ✅ APPROVED**
  - Overall Grade: A- (93/100)
  - Code Quality: 95/100 (Excellent)
  - Security: 100/100 (Perfect)
  - Documentation: 95/100 (Excellent)
  - Feature Completeness: 92/100 (Good)
  - Test Coverage: 85/100 (Good)
  - **Key Finding:** Development dependencies removed for production deployment
  - Tool Analysis: 215 tools total (96% mature, 3 buggy tools auto-disabled)
  - Documentation Analysis: 838 files reviewed
  - Gap Prioritization: High/Medium/Low with effort estimates
  - Production Readiness Checklist
  - Recommendations for short-term and long-term improvements

### Root Directory Reorganization (January 8, 2026) 📁 **CLEANUP COMPLETE**

Complete consolidation and reorganization of temporary documentation files:

- **[Root Directory Consolidation](history/2026/ROOT-DOCS-REORGANIZATION.md)** ⭐ **NEW (Jan 8)**
  - Cleaned up 19 temporary fix documentation files from root
  - Consolidated Chart.js and Pro Dashboard fixes into single document
  - Root directory now contains only 6 essential files
  - All historical information preserved in proper hierarchy
  
- **[CHART-JS-PRO-DASHBOARD-CONSOLIDATION.md](history/2026/fixes/CHART-JS-PRO-DASHBOARD-CONSOLIDATION.md)** ⭐ **NEW (Jan 8)**
  - Comprehensive consolidation of all Chart.js and Pro Dashboard fixes
  - Covers 15 root MD files → 1 consolidated reference
  - Technical architecture, testing procedures, and lessons learned
  - Cross-referenced with detailed docs in `docs/fixes/` and `docs/troubleshooting/`
  
- **[pro-dashboard-visual-test-guide.md](developer/testing-docs/pro-dashboard-visual-test-guide.md)** ⭐ **MOVED (Jan 8)**
  - Visual testing guide for Pro Dashboard charts
  - Moved from root to proper testing documentation location
  - Complete visual reference with expected chart appearances

**Files Consolidated:**
- 8 Chart.js fix summaries
- 4 Pro Dashboard fix summaries  
- 2 Pull request summaries
- 3 Implementation summaries
- 1 Visual test guide
- 1 Monitoring tab summary

### Dead Letter Queue & SLA Prioritization (January 3, 2026) ⭐ **NEW FEATURES**

Enterprise-grade failure handling and intelligent job prioritization for WordPress-native cron:

- **[dead-letter-queue.md](developer/architecture/dead-letter-queue.md)** ⭐ **NEW (Jan 3)**
  - Persistent storage for failed webhooks, cron jobs, async tools, and queue items
  - Automatic retry with exponential backoff + jitter (prevents thundering herd)
  - Max 1000 items with 30-day retention and weekly cleanup cron
  - Admin UI at `wp-admin/admin.php?page=wp-mcp-ai-dlq-manager`
  - WP-CLI commands: `wp mcp-ai dlq list/stats/retry/dismiss/delete/purge/clear`
  - Integration: Job Queue Manager, Job Notifier, Crawl4AI
  
- **[sla-prioritization.md](developer/architecture/sla-prioritization.md)** ⭐ **NEW (Jan 3)**
  - Three-tier SLA system: Real-time (<1s), Near real-time (1-30s), Batch (>30s)
  - Little's Law capacity planning (`L = λ × W`) for optimal worker allocation
  - Per-tier concurrency limits (realtime: 5, near-realtime: 3, batch: 2)
  - Automatic tier inference from tool capabilities
  - Tuning recommendations and queue health monitoring
  - WP-CLI commands: `wp mcp-ai sla status/tune/analyze/enable/disable`

- **Enhanced Admin UI:**
  - DLQ Manager page with filters, bulk actions, and statistics
  - Cron Manager shows DLQ stats and SLA tier configuration
  - WordPress Dashboard widget for at-a-glance queue health
  - Color-coded status indicators (green/yellow/red)

- **Updated Documentation:**
  - `ORCHESTRATION-LAYER-ARCHITECTURE.md` - New DLQ & SLA section (20KB → 30KB)
  - `job-notification-system.md` - Webhook retry and DLQ integration
  - Complete API reference and troubleshooting guides

**Impact:** Transforms WordPress cron from "fire-and-forget" to production-grade orchestration with failure recovery, SLA guarantees, and capacity management.

### Gap Documentation Review (January 3, 2026) 🎉 **100% HIGH-PRIORITY COMPLETE**

Comprehensive review of all gap documentation with exceptional results:

- **[GAP_DOCUMENTATION_REVIEW_SUMMARY.md](history/2026/implementations/GAP_DOCUMENTATION_REVIEW_SUMMARY.md)** ⭐ **NEW (Jan 3)**
  - **🎉 100% high-priority completion achieved** (10 of 10 items complete)
  - Quality Score: 98/100 (up from 95/100)
  - Production Readiness: 98/100 (up from 95/100)
  - All critical gaps addressed including:
    - Output Escaping (66 systematic fixes) ✅
    - CI/CD Quality Gates (GitHub Actions active) ✅
    - Code Coverage Dashboard (Codecov integration) ✅
    - OpenAI Batch API (50% cost reduction) ✅
    - OpenAI Moderation API (11 violation categories) ✅
    - Gemini Batch Embeddings, Safety Settings, Thinking Mode ✅
  - Medium-Priority: 67% complete (8 of 12 items)
  - Status: **Production Ready** ✅

- **[GAP_DOCUMENTATION_STATUS_UPDATE_2026-01-03.md](history/2025/summaries/GAP_DOCUMENTATION_STATUS_UPDATE_2026-01-03.md)** ⭐ **NEW (Jan 3)**
  - Master status document (19KB) with detailed analysis
  - All 6 gap documents reviewed and updated
  - Complete implementation progress tracking
  - Phase completion status for OpenAI and Gemini APIs
  - Consolidated priority tracking and recommendations

### Code Coverage Dashboard (January 3, 2026) ⭐ **NEW FEATURE**

Complete code coverage tracking and visualization system:

- **[CODE_COVERAGE_DASHBOARD.md](developer/testing-docs/CODE_COVERAGE_DASHBOARD.md)** ⭐ **NEW (Jan 3)**
  - Codecov integration with badge ✅
  - Automatic coverage reporting in CI/CD
  - Interactive online dashboard at codecov.io
  - Local HTML dashboard generation
  - Component-based coverage tracking
  - Coverage targets: 70%+ core, 80%+ REST API
  - PHPUnit with Xdebug for PHP coverage
  - Jest for JavaScript coverage
  - Instructions for viewing and generating reports

### Code Review and Repository Organization (January 2, 2026)

Post-December 23 changes review with historical tool count verification (superseded by the May 17, 2026 Rev 2.0 fact sheet):

- **[CODE_REVIEW_2026-01-02.md](history/2025/code-reviews/CODE_REVIEW_2026-01-02.md)** ⭐ **NEW (Jan 2)**
  - Comprehensive code review (A- grade, 92/100)
  - Security: 10/10 (zero vulnerabilities)
  - JavaScript: 10/10 (ESLint clean)
  - Architecture: 9.5/10 (excellent design)
  - Historical tool count verification completed
    - Superseded current framing: ~830 tools (~195 base + ~635 Pro)
    - Live registry remains authoritative
  - PHP linting results: 1,083 errors, 1,294 warnings
  - 235 auto-fixable issues identified
  - Production ready status confirmed

- **[CODE_REVIEW_SUMMARY_2026-01-02.md](history/2025/code-reviews/CODE_REVIEW_SUMMARY_2026-01-02.md)** ⭐ **NEW (Jan 2)**
  - Quick summary of code review findings
  - Score breakdown by category
  - Actions taken and documentation updates
  - Tool inventory verification details
  - Linting results and recommendations

- **[ROOT_DIRECTORY_ORGANIZATION_2026-01-02.md](history/2025/documentation/ROOT_DIRECTORY_ORGANIZATION_2026-01-02.md)** ⭐ **NEW (Jan 2)**
  - Root directory cleanup: 15 → 7 files
  - Moved 6 fix documents to `docs/fixes/`
  - Moved 2 implementation summaries to `docs/implementation-summaries/`
  - Updated all cross-references
  - Created `docs/implementation-summaries/README.md`
  - Improved repository organization and documentation discovery

---

## 🆕 Weekly Summaries

### Weekly Commits Summary (December 16-23, 2025)
Comprehensive consolidation of all commits and changes from the past week:

- **[WEEKLY_COMMITS_SUMMARY_2025-12-23.md](history/2025/WEEKLY_COMMITS_SUMMARY_2025-12-23.md)** ⭐ **NEW (Dec 23)**
  - **COMPLETE WEEKLY REVIEW** of all commits from December 16-23, 2025
  - Primary PR #2364: Profession model architecture improvements
  - 2 commits reviewed, 300+ files changed, ~100,000 lines
  - Major changes: Profession test model re-architecture, model settings merge fix
  - New features: 6 AI integrations (Gemini Geospatial, OpenAI Batch, Moderation, GPT-5.2, GPT-Image-1.5, Symfony Process)
  - Bug fixes: 11 major fixes (async tools, SSE streaming, chat UI, security)
  - Documentation: Status updates, consolidation, organization (549 files)
  - Code quality: Improved to 98/100 (97.5% issue reduction)
  - Testing: 40+ new test cases, comprehensive coverage
  - Breaking changes: Pro tool reorganization (6 tools moved)
  - Migration guide included
  - Statistics and next steps documented
  - Zero information loss - everything preserved

---

## 🆕 Master Consolidation Documents (December 20-22, 2025) ⭐ **START HERE**

### Complete Consolidation
Comprehensive consolidation of ALL fixes, summaries, code reviews, and improvements from 2025:

- **[CONSOLIDATED_IMPLEMENTATION_SUMMARIES_2025.md](history/2025/summaries/CONSOLIDATED_IMPLEMENTATION_SUMMARIES_2025.md)** ⭐ **NEW (Dec 22)**
  - **CENTRAL INDEX** of all major implementations, fixes, and improvements completed in 2025
  - Quick navigation to all feature implementations, API enhancements, bug fixes
  - Includes Gemini Geospatial, OpenAI Batch/Moderation, IGCSE Teams, code quality improvements
  - Complete cross-references to detailed implementation documents
  - Statistics and quality metrics summary
  - [2025 Implementation History Index](history/2025/INDEX.md) - Directory structure navigation

- **[MASTER_CONSOLIDATION_2025.md](history/2025/summaries/MASTER_CONSOLIDATION_2025.md)** ⭐ **PRIMARY REFERENCE (Dec 20)**
  - **SINGLE SOURCE OF TRUTH** for all 2025 work
  - Complete consolidation of 55+ source documents
  - Zero information loss - everything preserved
  - Organized by: Code Reviews, Fixes, Features, Security, Testing
  - 1,000+ lines, comprehensive reference
  - Cross-references to all original documents

- **[CONSOLIDATION_MAP.md](history/2025/summaries/CONSOLIDATION_MAP.md)** ⭐ **NAVIGATION GUIDE**
  - Detailed map showing what was consolidated from where
  - Section-by-section source document mapping
  - Verification checklist ensuring zero information loss
  - Document relationship diagrams
  - Usage guidelines for finding information

**What's Consolidated:**
- ✅ All 5 December 2025 code reviews (CODE_REVIEW_2025-12-*.md)
- ✅ IMPROVEMENTS_SUMMARY.md (Dec 19, A grade 98/100)
- ✅ CONSOLIDATED_BUGS_AND_FIXES.md (689 lines, all bugs)
- ✅ CONSOLIDATED_SESSION_SUMMARIES.md (469 lines, all sessions)
- ✅ All fix documentation from docs/ and docs/fixes/
- ✅ References to 87 archived summaries
- ✅ Security, testing, performance information
- ✅ Pro addon tools (38 tools documented)
- ✅ GPT-5.2 model family (6 variants)

**Key Achievements in 2025:**
- Overall Quality Score: 98/100 (Excellent)
- Code Standards: 96% reduction in violations (20,000+ → <1,000)
- Security: 100/100 (zero critical vulnerabilities)
- Documentation: 535+ files (100/100 quality score)
- Testing: 504 test files, ~70% coverage

---

---

## 🆕 Documentation Quality Review (December 29, 2025) ⭐ **NEW**

### Comprehensive Documentation Review and Assessment
Complete review of all implementations vs. documentation coverage:

- **[DOCUMENTATION_REVIEW_SUMMARY.md](history/2026/implementations/DOCUMENTATION_REVIEW_SUMMARY.md)** ⭐ **NEW (Dec 29)**
  - **Grade A (95/100)** - Excellent documentation quality
  - 659 documentation files reviewed
  - 100% major feature coverage verified
  - Zero significant documentation gaps found
  - All 2025 implementations fully documented
  - 717 broken links fixed in December 2025 (100% success)
  - Detailed recommendations for minor enhancements
  - [Full Detailed Review](history/2025/documentation/DOCUMENTATION_REVIEW_2025-12-29.md)

---

## 🆕 Project Management System Documentation (December 24, 2025) ⭐ **NEW**

### Comprehensive Project Management Gap Analysis and Strategy
Complete review and enhancement of project management capabilities for the NV oOS repository:

- **[PROJECT_MANAGEMENT_GAP_ANALYSIS.md](project/PROJECT_MANAGEMENT_GAP_ANALYSIS.md)** ⭐ **NEW (Dec 24)**
  - Comprehensive gap analysis of internal WordPress PM features and GitHub repository management
  - 14 identified gaps with priority-based recommendations and effort estimates
  - 4-phase implementation roadmap (13-17 business days)
  - Success metrics and ROI analysis

- **[ROADMAP.md](ROADMAP.md)** ⭐ **NEW (Dec 24)**
  - Public product roadmap with vision and strategic direction
  - Release planning through v2.0.0 (Sep 2026) and beyond
  - Community priority tracking and 2026 release calendar

- **[MILESTONE_STRATEGY.md](project/MILESTONE_STRATEGY.md)** ⭐ **NEW (Dec 24)**
  - Milestone management strategy for release planning
  - Complete milestone lifecycle and automation integration

- **[LABEL_STRATEGY.md](project/LABEL_STRATEGY.md)** ⭐ **NEW (Dec 24)**
  - Complete label taxonomy: 50 labels across 7 categories
  - Automatic labeling workflows and integration with GitHub Projects

- **[RELEASE_PROCESS.md](project/releases/RELEASE_PROCESS.md)** ⭐ **NEW (Dec 24)**
  - Complete release management process with checklists
  - Emergency hotfix and rollback procedures

## 🆕 Latest Additions (December 20, 2025)

### Documentation Status Updates (CURRENT) ⭐ **NEW**
Comprehensive review and update of documentation completion status across repository:

- **[DOCUMENTATION_UPDATE_STATUS_2025-12-20.md](history/2025/documentation/DOCUMENTATION_UPDATE_STATUS_2025-12-20.md)** ⭐ **NEW**
  - Systematic tracking document for reviewing all 549 documentation files
  - Progress tracker: 10 of 549 documents updated (1.8%)
  - Prioritized 5-tier review structure
  - Completion methodology documented
  - Quality score improvements tracked (95→98/100)
  
- **Updated Documentation Files (December 20, 2025):**
  - [GAP_ANALYSIS_EXECUTIVE_SUMMARY.md](history/2025/summaries/GAP_ANALYSIS_EXECUTIVE_SUMMARY.md) - Marked 4 of 5 high-priority gaps complete
  - [ACTION_ITEMS.md](history/2025/summaries/ACTION_ITEMS.md) - Output escaping, input sanitization, JSDoc marked complete
  - [QUICK_WINS_GAP_FIXES.md](history/2025/summaries/QUICK_WINS_GAP_FIXES.md) - CI/CD gates, error documentation complete
  - [PLUGIN_GAP_ANALYSIS.md](history/2025/summaries/PLUGIN_GAP_ANALYSIS.md) - PHP and JavaScript sections marked resolved
  - [REMAINING_ISSUES.md](history/2025/summaries/REMAINING_ISSUES.md) - 97.5% PHPCS reduction documented
  - [CONSOLIDATED_BUGS_AND_FIXES.md](history/2025/summaries/CONSOLIDATED_BUGS_AND_FIXES.md) - Status updated to 98/100
  - README.md - Tool count corrected (71→95 core, 109→133 total)
  - CHANGELOG.md - Gemini integration and documentation updates added

**Key Updates Documented:**
- ✅ Output escaping: 66 systematic fixes completed
- ✅ CI/CD quality gates: GitHub Actions with PHPCS, ESLint, PHPUnit, CodeQL
- ✅ Security scanning: CodeQL active
- ✅ Input sanitization: Security score 100/100
- ✅ JavaScript documentation: JSDoc added, ESLint passing
- ✅ CodeSniffer: 97.5% reduction (4,410 → ~40 issues)
- ✅ Tool count methodology: Validated variants counted as same tool

### Gemini API Integration Gap Analysis (December 20, 2025)
Comprehensive analysis and documentation of Gemini integration capabilities:

- **[GEMINI_INTEGRATION_GAP_ANALYSIS.md](features/ai-providers/gemini/GEMINI_INTEGRATION_GAP_ANALYSIS.md)** ⭐ **NEW**
  - 14 enhancement opportunities identified across 5 categories
  - Missing API endpoints: Batch embeddings, context caching, thinking mode
  - Incomplete features: Enhanced image editing with masks, video analysis
  - Tool enhancements and developer experience improvements
  - Cost savings potential: 68% with context caching

- **[GEMINI_INTEGRATION_EXECUTIVE_SUMMARY.md](features/ai-providers/gemini/GEMINI_INTEGRATION_EXECUTIVE_SUMMARY.md)** ⭐ **NEW**
  - Current state: 15 of 30 major endpoints implemented (50%)
  - Top 5 enhancement opportunities with ROI analysis
  - Implementation roadmap with 4 phases (78-108 hours)
  - Cost savings analysis and production recommendations

- **Related Gemini Documentation:**
  - [GEMINI_CAPABILITIES_MATRIX.md](reference/api/gemini/GEMINI_CAPABILITIES_MATRIX.md) - Feature comparison matrix
  - [GEMINI_INTEGRATION_ANALYSIS_INDEX.md](features/ai-providers/gemini/GEMINI_INTEGRATION_ANALYSIS_INDEX.md) - Navigation guide
  - [GEMINI_OPENAI_TOOLS_ARCHITECTURE.md](features/ai-providers/gemini/GEMINI_OPENAI_TOOLS_ARCHITECTURE.md) - Architecture docs
  - [GEMINI_TOOL_SANITIZATION_FIX.md](history/2025/fixes/gemini/GEMINI_TOOL_SANITIZATION_FIX.md) - Implementation details

### Hugging Face Integration (December 23, 2025)
Complete integration of Hugging Face capabilities including Inference API and Dataset Viewer:

#### Hugging Face Datasets - Dataset Viewer API Integration ⭐ **NEW (Dec 23)**
Access 50+ popular datasets directly from WordPress without downloading:

- **[HUGGINGFACE_DATASETS_HOW_TO.md](features/HUGGINGFACE_DATASETS_HOW_TO.md)** ⭐ **NEW**
  - Complete step-by-step how-to guide with real examples
  - Setup and configuration walkthrough
  - All 11 dataset tools explained with expected outputs
  - WordPress integration patterns (comments, posts, WooCommerce)
  - Advanced patterns (chaining tools, caching, batch processing)
  - REST API usage with cURL, JavaScript, jQuery
  - Troubleshooting guide with solutions
  - Best practices for production use
  - 1,139 lines, comprehensive guide

- **[huggingface-datasets-code-examples.md](examples/huggingface-datasets-code-examples.md)** ⭐ **NEW**
  - 30+ complete, working code examples
  - Basic PHP usage of all dataset tools
  - AI Assistant conversation examples
  - REST API examples (cURL, Fetch, jQuery)
  - WordPress shortcodes and widgets
  - WooCommerce product review sentiment analysis
  - Complete comment moderation plugin example
  - Copy-paste ready code snippets
  - 962 lines, production-ready examples

- **[HUGGINGFACE_DATASETS_QUICK_START.md](features/ai-providers/huggingface/HUGGINGFACE_DATASETS_QUICK_START.md)**
  - Quick reference guide for fast access
  - Browse datasets in admin UI
  - AI Assistant usage examples
  - Available tools reference
  - Top datasets by use case
  - Tips and troubleshooting

- **[HUGGINGFACE_TOP_DATASETS.md](features/ai-providers/huggingface/HUGGINGFACE_TOP_DATASETS.md)**
  - 50+ curated free datasets catalog
  - Organized by category (NLP, Vision, Audio, Multimodal)
  - Use cases and integration priority
  - Dataset descriptions and sizes
  - WordPress-specific applications

**Dataset Tools (11 Total):**
- `huggingface_dataset_is_valid` - Check dataset availability
- `huggingface_dataset_get_info` - Get metadata and description
- `huggingface_dataset_list_splits` - List train/test/validation splits
- `huggingface_dataset_preview_rows` - Preview first N rows
- `huggingface_dataset_get_rows` - Get paginated rows
- `huggingface_dataset_search` - Search within dataset content
- `huggingface_dataset_filter` - Filter with SQL-like WHERE clauses
- `huggingface_dataset_get_statistics` - Get column statistics
- `huggingface_dataset_get_size` - Get dataset size info
- `huggingface_dataset_get_parquet` - Get Parquet download URLs
- `huggingface_recommended_datasets` - Smart dataset recommendations

**Key Features:**
- Query 50+ datasets without downloading
- Search, filter, and paginate dataset rows
- Caching with configurable TTL (default: 1 hour)
- Rate limiting (60 requests/hour, upgradeable)
- WordPress integration patterns
- AI Assistant ready
- Admin UI for browsing datasets

#### Hugging Face Inference API (December 22, 2025)
Complete integration of Hugging Face Inference API as a provider for open-source models:

- **[HUGGINGFACE_SETUP.md](features/ai-providers/huggingface/HUGGINGFACE_SETUP.md)** ⭐ **NEW**
  - Step-by-step setup guide for Hugging Face provider
  - API token generation and configuration
  - Model selection guide (Llama, Mistral, Phi, Qwen, and more)
  - Inference Endpoints setup for production workloads
  - Troubleshooting common issues
  - Cost optimization and best practices
  - Comparison with other providers

**Key Features:**
- OpenAI-compatible API interface
- Access to thousands of open-source models
- Flexible pricing (free tier, Pro, Inference Endpoints)
- Support for custom fine-tuned models
- Privacy-friendly (can self-host)
- Integrated with provider priority and fallback system

### NVIDIA NIM Integration (April 2026)
Cloud AI inference via NVIDIA's optimized model platform with 40+ models:

- **[NVIDIA_NIM_SETUP.md](features/ai-providers/nvidia/NVIDIA_NIM_SETUP.md)** ⭐ **NEW**
  - Step-by-step setup guide for NVIDIA NIM provider
  - API key generation via build.nvidia.com
  - Getting Started wizard and Settings page configuration
  - Self-hosted NIM container support
  - Available models catalog (Llama, Mistral, Nemotron, Gemma 4/3/2, Qwen, DeepSeek)
  - Troubleshooting common issues

**Key Features:**
- OpenAI-compatible API interface
- 40+ optimized models (Llama 3.x, Mistral, Nemotron, Gemma 4/3/2, Qwen, DeepSeek R1)
- Cloud inference via `integrate.api.nvidia.com` or self-hosted NIM containers
- Integrated with provider priority and fallback system
- Getting Started wizard support for first-time setup

### GPT-5.2 Model Support (December 16, 2025)
Complete OpenAI GPT-5.2 model family integration with comprehensive testing and documentation:

- **[CODE_REVIEW_2025-12-16.md](history/2025/code-reviews/CODE_REVIEW_2025-12-16.md)** ⭐ **NEW**
  - Complete code review of PR #2144 (GPT-5.2 model support)
  - 6 model variants documented: base, pro, instant, thinking, and dated versions
  - 400K token context window analysis (2x GPT-5.1)
  - Rate limits, pricing, and fallback chains verified
  - 100% test coverage confirmed
  - Security and performance analysis (A+ grades)
  - Ready for production deployment

**Key Achievements:**
- ✅ 6 new GPT-5.2 model variants added to model config
- ✅ 400K context window support (2x previous generation)
- ✅ Comprehensive PHPUnit test coverage (100%)
- ✅ CHANGELOG.md updated with complete specifications
- ✅ README.md model table updated
- ✅ Zero security concerns identified
- ✅ Backward compatible implementation
- 📊 Impact: Enhanced AI capabilities, larger document processing, better reasoning

## Previous Additions (December 9, 2025)

### Symfony Phase 2B: Process Integration (COMPLETE)
Symfony Process component integration for Pro addon tools completed:

- **[SYMFONY_PHASE2B_PROCESS_INTEGRATION.md](history/2025/implementations/symfony-phases/SYMFONY_PHASE2B_PROCESS_INTEGRATION.md)** ⭐ **NEW**
  - Complete migration guide for Symfony Process integration
  - 6 Pro tools migrated from direct exec() calls
  - 2 services migrated (Jukebox, Video Frame Extractor)
  - Process Service wrapper implementation details
  - Enhanced security, timeout management, error handling

- **[SYMFONY_SESSION_2025-12-09.md](history/2025/implementations/symfony-phases/SYMFONY_SESSION_2025-12-09.md)**
  - December 9 session summary
  - Symfony Phase 2A completion (tool validation)
  - 10 tools migrated to Symfony Validator pattern

**Key Achievements:**
- ✅ COMPLETE: 14 exec() calls replaced with Symfony Process
- ✅ Enhanced security with proper argument escaping
- ✅ Configurable timeouts and graceful error handling
- ✅ WordPress-friendly wrappers with WP_Error integration
- 📊 Impact: Safer process execution, better error reporting, improved maintainability

## Previous Updates (December 8, 2025)

### Symfony Integration Analysis
Comprehensive evaluation of Symfony framework components for NV oOS enhancement:

- **[SYMFONY_INTEGRATION_EXECUTIVE_SUMMARY.md](history/2025/implementations/integrations/SYMFONY_INTEGRATION_EXECUTIVE_SUMMARY.md)** ⭐ **START HERE**
  - Decision-maker focused overview
  - Financial analysis: $63-84K investment, 275% ROI over 5 years
  - Clear recommendations and next steps
  - 14KB, quick read (~15 minutes)

- **[SYMFONY_AI_INTEGRATION_ANALYSIS.md](history/2025/implementations/integrations/SYMFONY_AI_INTEGRATION_ANALYSIS.md)**
  - Deep-dive on Symfony AI capabilities vs NV oOS features
  - Semantic search/RAG implementation proposal
  - Phase-based rollout plan (Q1-Q3 2026)
  - 26KB, technical analysis

- **[SYMFONY_UTILITIES_RECOMMENDATIONS.md](history/2025/implementations/integrations/SYMFONY_UTILITIES_RECOMMENDATIONS.md)**
  - Component-by-component evaluation (8 Symfony components)
  - Validator, Cache, Filesystem integration strategies
  - Detailed migration plans with code examples
  - 30KB, implementation guide

**Key Findings:**
- ✅ RECOMMENDED: Symfony Validator, Cache, Filesystem, AI Embeddings, Process
- ❌ NOT RECOMMENDED: Full AI framework, MCP SDK replacement, Form, Console, Serializer
- 📊 Impact: Remove 6,000-8,000 lines of code, 40-60% performance improvement
- 💰 Investment: $63-84K over 6 months | ROI: 275% over 5 years

## Previous Updates (December 6-7, 2025)

### Comprehensive Gap Analysis Suite
- **[GAP_ANALYSIS_EXECUTIVE_SUMMARY.md](history/2025/summaries/GAP_ANALYSIS_EXECUTIVE_SUMMARY.md)** - Executive overview of comprehensive gap analysis
- **[PLUGIN_GAP_ANALYSIS.md](history/2025/summaries/PLUGIN_GAP_ANALYSIS.md)** - Full gap analysis across 9 categories (23KB, 35 gaps identified)
- **[QUICK_WINS_GAP_FIXES.md](history/2025/summaries/QUICK_WINS_GAP_FIXES.md)** - Step-by-step quick fix implementations with code examples (22KB)

**📋 Documentation Reorganization (November 18, 2025):**
- 95+ historical documents moved to organized archive structure
- Root directory now contains only 5 essential documents (README, CONTRIBUTING, SECURITY, CHANGELOG, BUILD)
- All documentation preserved in [docs/archive/](history/archive/) with logical organization:
  - [implementations/](history/archive/#implementations) - Feature implementation details
  - [phases/](history/archive/#phases) - Development phase documents
  - [fixes/](history/archive/#fixes) - Bug fixes and issue resolutions
  - [features/](history/archive/#features) - Feature specifications
  - [code-reviews/](history/archive/#code-reviews) - Historical code reviews
  - [testing/](history/archive/#testing) - Test infrastructure documentation
- **NEW (December 3, 2025):** [CONSOLIDATED_BUGS_AND_FIXES.md](history/2025/summaries/CONSOLIDATED_BUGS_AND_FIXES.md) - Comprehensive bugs and fixes report with Pro addon updates
- **NEW (December 4, 2025):** [CODE_REVIEW_2025-12-04.md](history/2025/code-reviews/CODE_REVIEW_2025-12-04.md) - Complete code review and enhancement update
- **NEW (December 6, 2025):** [CODE_REVIEW_2025-12-06.md](history/2025/code-reviews/CODE_REVIEW_2025-12-06.md) - Comprehensive code review with 96/100 score - security audit, quality analysis, documentation assessment
- Consolidated report: [TESTING_AND_QUALITY_REPORT.md](developer/testing-docs/TESTING_AND_QUALITY_REPORT.md) - Complete testing and code quality analysis

---

## 📚 Quick Navigation

### For New Users
1. [README.md](../README.md) - Start here for overview and installation
2. **Getting Started Wizard** ⭐ — Activate the plugin and follow the 4-step wizard (`NV oOS → Getting Started`) to connect a provider and create your first assistant in under 2 minutes
3. [mcp-ai-plugin-setup-checklist.md](getting-started/installation-setup/mcp-ai-plugin-setup-checklist.md) - Step-by-step setup guide
4. [google-oauth-setup.md](getting-started/installation-setup/google-oauth-setup.md) - Google OAuth setup for Gmail integration
5. [remote-client-quickstart.md](getting-started/quick-starts/remote-client-quickstart.md) - Quick start for remote clients
6. [BEST_PRACTICES.md](developer/best-practices/BEST_PRACTICES.md) - Best practices and recommendations

### For Developers
1. **[CONSOLIDATED_BUGS_AND_FIXES.md](history/2025/summaries/CONSOLIDATED_BUGS_AND_FIXES.md)** - **NEW:** Comprehensive bugs and fixes report (Pro addon, async execution, SSE streaming, code quality)
2. **[TESTING_AND_QUALITY_REPORT.md](developer/testing-docs/TESTING_AND_QUALITY_REPORT.md)** - Complete testing and quality analysis (2,106 tests, code quality, security audit)
3. [CODE-REVIEW-MASTER.md](developer/best-practices/CODE-REVIEW-MASTER.md) - Comprehensive code review (95/100 score)
4. [DEVELOPMENT-HISTORY.md](visual-guides/misc/DEVELOPMENT-HISTORY.md) - Consolidated development history and milestones
5. [TECHNICAL-REFERENCE.md](reference/technical/TECHNICAL-REFERENCE.md) - Consolidated technical fixes and implementations
6. [ACTION_ITEMS.md](history/2025/summaries/ACTION_ITEMS.md) - Prioritized development tasks
7. [tool-reference.md](reference/tools/tool-reference.md) - Complete tool catalog
8. [tool-grouping.md](reference/tools/tool-grouping.md) - Tool categorization system
9. [rest-api.md](reference/api/rest-api.md) - REST API reference

### For System Administrators
1. [deployment-troubleshooting.md](getting-started/installation-setup/deployment-troubleshooting.md) - Troubleshooting guide
2. [mcp-server-authentication.md](reference/api/mcp-server-authentication.md) - Authentication setup
3. [google-oauth-setup.md](getting-started/installation-setup/google-oauth-setup.md) - Google OAuth setup for Gmail integration
4. [tools-manager.md](admin-guides/tools/tools-manager.md) - Tools Manager admin interface guide
5. [rate-limit-protection.md](features/performance/rate-limit-protection.md) - Rate limiting configuration
6. [multisite-support.md](getting-started/installation-setup/multisite-support.md) - Multisite considerations
7. [mesh-compute-pooling.md](features/federation/mesh-compute-pooling.md) - Distributed compute pooling across sites

### Historical Documentation
- **[Archive Directory](history/archive/README.md)** - 95+ historical documents organized by category
  - Implementation summaries, phase documents, fix reports, features, code reviews, testing docs

---

## 📖 Core Documentation

### NPM Package Distribution Documentation ⭐ **NEW (Feb 5, 2026)**

**Can parts of this plugin be distributed as NPM packages? YES!**

- **[NPM_PACKAGE_DISTRIBUTION.md](project/releases/NPM_PACKAGE_DISTRIBUTION.md)** ⭐ **NEW**
  - Quick start guide for NPM package extraction
  - Executive summary with key findings (67 JS files analyzed, 15+ extractable components)
  - Timeline: 8-12 weeks for first three packages, 2-3 weeks for pilot
  - Resource requirements: 1-2 developers at 50-75% time
  - [Full Documentation →](project/releases/npm-packages/README.md)

**Complete NPM Package Documentation Suite** (1,582 lines, 42KB):
- **[npm-packages/README.md](project/releases/npm-packages/README.md)** - Index and quick reference
- **[npm-packages/STRATEGY_BLUEPRINT.md](project/releases/npm-packages/STRATEGY_BLUEPRINT.md)** - Decision-making framework
- **[npm-packages/EXTRACTION_GUIDE.md](project/releases/npm-packages/EXTRACTION_GUIDE.md)** - Technical implementation
- **[npm-packages/COMPONENT_ANALYSIS.md](project/releases/npm-packages/COMPONENT_ANALYSIS.md)** - Detailed component evaluation

**Key Findings:**
- ✅ Tier 1 Components (Ready Now): Markdown renderer (0/10 WP dep), event system (0-2/10), storage utilities (1/10)
- ⚙️ Tier 2 Components (Minor Changes): Audio toolkit, transcription, file uploads
- ❌ Not Suitable: Admin interfaces, REST endpoints, WordPress-specific code
- 💰 Low risk, high value opportunity for brand building and community engagement

---

### 🆕 Key Reference Documents - MASTER CONSOLIDATION

**🎯 START HERE - Consolidated Master Documents:**

| Document | Description | Audience |
|----------|-------------|----------|
| **[CONSOLIDATED_BUGS_AND_FIXES.md](history/2025/summaries/CONSOLIDATED_BUGS_AND_FIXES.md)** | **⭐ MASTER:** ALL bugs, fixes, improvements (Dec 7, 2025) - Pro tools, async execution, output escaping, site creator, SSE streaming, CodeSniffer cleanup | Developers/QA |
| **[CONSOLIDATED_SESSION_SUMMARIES.md](history/2025/summaries/CONSOLIDATED_SESSION_SUMMARIES.md)** | **⭐ MASTER:** ALL development sessions consolidated - December 2025, November 2025, archived sessions with complete work history | Developers/PM |
| **[CODE-REVIEW-MASTER.md](developer/best-practices/CODE-REVIEW-MASTER.md)** | **⭐ MASTER:** Consolidated code reviews - 96/100 score, all categories, review history | Developers/QA |
| **[TESTING_AND_QUALITY_REPORT.md](developer/testing-docs/TESTING_AND_QUALITY_REPORT.md)** | Comprehensive testing analysis - 2,106 tests, 73.4% pass rate, code quality metrics | Developers/QA |

**Individual Code Reviews (For Reference):**

| Document | Description | Audience |
|----------|-------------|----------|
| [CODE_REVIEW_2025-12-06.md](history/2025/code-reviews/CODE_REVIEW_2025-12-06.md) | Latest comprehensive review (Dec 6, 2025) - 96/100 score, 21KB analysis | Developers/QA |
| [CODE_REVIEW_2025-12-04.md](history/2025/code-reviews/CODE_REVIEW_2025-12-04.md) | Previous review - enhancements and improvements | Developers/QA |
| [REMAINING_ISSUES.md](history/2025/summaries/REMAINING_ISSUES.md) | Active code quality issues tracking | Developers |
| [DEVELOPMENT-HISTORY.md](visual-guides/misc/DEVELOPMENT-HISTORY.md) | Chronological development history | Developers |
| [TECHNICAL-REFERENCE.md](reference/technical/TECHNICAL-REFERENCE.md) | Consolidated technical documentation | Developers |
| [CODE-REVIEW-MASTER.md](developer/best-practices/CODE-REVIEW-MASTER.md) | Comprehensive code review (95/100 score) | Developers |

### Getting Started

| Document | Description | Audience |
|----------|-------------|----------|
| [README.md](../README.md) | Main plugin documentation with features, installation, and usage | Everyone |
| [USE_CASES_AND_QUICKSTARTS.md](getting-started/USE_CASES_AND_QUICKSTARTS.md) | Comprehensive use cases and quickstart guides — 14+ categories including Google Workspace, Vision Analysis, Workflow Builder, Deep Research, Chat SPA, and Pro SPA (Rev 3.0) | Everyone |
| [QUICK_START_5_MINUTES.md](getting-started/QUICK_START_5_MINUTES.md) | 5-minute quick start guide from zero to first chat | Beginners |
| [mcp-ai-plugin-setup-checklist.md](getting-started/installation-setup/mcp-ai-plugin-setup-checklist.md) | Complete setup checklist for new installations | Admins |
| [BEST_PRACTICES.md](developer/best-practices/BEST_PRACTICES.md) | Recommended practices for using NV oOS | All Users |
| **Onboarding Wizard** (built-in) | ⭐ **NEW:** 4-step Getting Started wizard at `/wp-admin/admin.php?page=wp-mcp-ai-getting-started`. 8 use-case presets seed fully-configured assistants with tools, system prompts, and temperatures. When the NV oOS Content Graph (or the bundled Graphify addon) is detected, a featured **Knowledge Graph Companion** is also offered — shown first and auto-selected. WCAG 2.1 accessible. See [README.md](../README.md#-installation). | Everyone |

### Architecture & Design

| Document | Description | Audience |
|----------|-------------|----------|
| [ARCHITECTURE.md](developer/architecture/ARCHITECTURE.md) | **UPDATED (Apr 2026):** High-level architecture overview — 13 providers, ~990 tool classes, 34 REST controllers, 64 services, full directory structure with file counts | Everyone |
| [REQUEST-FLOW-WALKTHROUGH.md](developer/architecture/REQUEST-FLOW-WALKTHROUGH.md) | **NEW (Apr 2026):** End-to-end chat request lifecycle trace — authentication → assistant → SSE → provider routing → agentic loop → tool execution → token budget → response | Everyone |
| [AGENTIC-WORKFLOW-VISUAL-SUMMARY.md](visual-guides/workflow/AGENTIC-WORKFLOW-VISUAL-SUMMARY.md) | **NEW:** Quick visual reference showing agentic workflow flow (print-friendly diagrams) | Everyone |
| [CURRENT-STATE-AGENTIC-WORKFLOW.md](developer/architecture/core/CURRENT-STATE-AGENTIC-WORKFLOW.md) | **NEW:** Current state documentation showing how assistants and processing work together for agentic workflows (comprehensive guide with examples) | Everyone |
| [agentic-workflow-architecture.md](developer/architecture/core/agentic-workflow-architecture.md) | Detailed agentic workflow architecture, optimizations, and testing | Developers |
| [ORCHESTRATION-LAYER-ARCHITECTURE.md](developer/architecture/orchestration/ORCHESTRATION-LAYER-ARCHITECTURE.md) | Novel orchestration layer differentiators vs standard SSE/MCP (20KB) | Developers |
| [dead-letter-queue.md](developer/architecture/dead-letter-queue.md) | **NEW (Jan 2026):** Dead Letter Queue for persistent failure handling (12KB) | Developers/Admins |
| [sla-prioritization.md](developer/architecture/sla-prioritization.md) | **NEW (Jan 2026):** SLA-based job prioritization with Little's Law capacity planning (16KB) | Developers/Admins |
| [ORCHESTRATION-DASHBOARD-IMPLEMENTATION.md](developer/architecture/orchestration/ORCHESTRATION-DASHBOARD-IMPLEMENTATION.md) | Complete implementation guide with code examples and PR #852 enhancements | Developers |
| [ORCHESTRATION-DASHBOARD-SUMMARY.md](developer/architecture/orchestration/ORCHESTRATION-DASHBOARD-SUMMARY.md) | User-friendly feature overview, use cases, and quick start guide | Users/Admins |
| [ORCHESTRATION-DASHBOARD-VISUAL-GUIDE.md](visual-guides/orchestration/ORCHESTRATION-DASHBOARD-VISUAL-GUIDE.md) | Visual walkthrough with UI layouts and component details | All Users |
| [ORCHESTRATION-DASHBOARD-FINDINGS.md](developer/architecture/orchestration/ORCHESTRATION-DASHBOARD-FINDINGS.md) | Documentation search findings and gap analysis | Developers/Admins |
| [RESOURCE-MANAGEMENT.md](features/performance/RESOURCE-MANAGEMENT.md) | Computer-implemented resource management system | Developers |
| [erlang-c-staffing-tools.md](features/erlang-c-staffing-tools.md) | **NEW (Apr 2026):** Erlang C queuing theory tools — staffing calculator, concurrency advisor, multi-channel staffing advisor, real-time queue health monitoring, `wp_mcp_ai_queue_alert` hook | Admins/Developers |
| [orchestration-budget-enforcement.md](developer/architecture/orchestration/orchestration-budget-enforcement.md) | Orchestration layer budget prediction and enforcement | Developers |
| [ORCHESTRATION_REFERENCE.md](reference/orchestration/ORCHESTRATION_REFERENCE.md) | **NEW (Apr 2026):** Complete orchestration reference — 10 workflow presets, 13 resource presets, PSO optimizer, tool execution, load balancer, reasoning, multi-agent, health, budget, hooks, storage keys | Developers/Admins |
| [assistant-storage-cpt-vs-cct.md](developer/architecture/integrations/assistant-storage-cpt-vs-cct.md) | CPT vs CCT storage architecture (20KB) | Developers |
| [assistant-tool-shortcuts.md](getting-started/first-steps/assistant-tool-shortcuts.md) | Prompt shortcuts system | Users/Devs |
| [base-vs-full-comparison.md](reference/technical/base-vs-full-comparison.md) | Base vs Full version comparison | Admins |
| [BUILD-ARTIFACTS-CLARIFICATION.md](operations/troubleshooting/common/BUILD-ARTIFACTS-CLARIFICATION.md) | Build artifacts and base vs core terminology clarification | Developers/Admins |
| [memory-limits.md](features/memory/memory-limits.md) | Memory management and limits | Developers |

### Proposals & Planning

| Document | Description | Audience |
|----------|-------------|----------|
| [PLAYWRIGHT_INTEGRATION_EVALUATION.md](project/proposals/PLAYWRIGHT_INTEGRATION_EVALUATION.md) | **NEW (Jan 2026):** Full technical evaluation of Playwright browser automation integration - Decision to create Pro tool `web_browser` (15KB) | Developers/Decision Makers |
| [WEB_BROWSER_PRO_TOOL_SUMMARY.md](project/proposals/WEB_BROWSER_PRO_TOOL_SUMMARY.md) | **NEW (Jan 2026):** Executive summary for web_browser Pro tool decision - Base version size management rationale (7KB) | Stakeholders/Admins |
| [TELEGRAM_MINI_APP_ENHANCEMENT_PROPOSAL.md](project/proposals/TELEGRAM_MINI_APP_ENHANCEMENT_PROPOSAL.md) | **NEW (Mar 2026):** Comprehensive Telegram Mini App enhancement - Stars payments, inline mode, deep linking, all 23 Pro toolkits integration, monetization strategy (41KB) | Developers/Stakeholders |
| **[GPT-REALTIME-2-UPGRADE-PROPOSAL.md](project/proposals/GPT-REALTIME-2-UPGRADE-PROPOSAL.md)** | **NEW (Jun 2026):** GPT-Realtime-2 upgrade proposal — beta→GA migration, WebRTC transport, Translate/Whisper models, reasoning effort, structured prompts | Developers/Decision Makers |
| **[GPT-REALTIME-2-IMPLEMENTATION-PLAN.md](project/proposals/GPT-REALTIME-2-IMPLEMENTATION-PLAN.md)** | **NEW (Jun 2026):** GPT-Realtime-2 implementation plan — 1,166-line comprehensive engineering specification with testing strategy | Developers |
| **[MCP_ASSISTANT_TOOLKIT_SCOPE_ENHANCEMENT.md](project/proposals/MCP_ASSISTANT_TOOLKIT_SCOPE_ENHANCEMENT.md)** | **NEW (Jun 2026):** MCP initialize assistant-scoped instructions & model preferences — architecture audit, industry research, implementation plan | Developers |
| **[fastapi-porting-implementation-plan.md](project/proposals/fastapi-porting-implementation-plan.md)** | **NEW (Jun 2026):** FastAPI porting implementation plan — Python FastAPI migration from legacy microservices | Developers |
| **[multi-channel-result-delivery-enhancement.md](project/proposals/multi-channel-result-delivery-enhancement.md)** | **NEW (Jun 2026):** Multi-channel result delivery UI — Telegram, Discord, WhatsApp, Google Chat in schedule modal | Developers |

### Integration Guides

| Document | Description | Audience |
|----------|-------------|----------|
| [google-oauth-setup.md](getting-started/installation-setup/google-oauth-setup.md) | Google OAuth 2.0 setup for Gmail integration | Admins/Users |
| [oauth-settings-architecture.md](developer/architecture/integrations/oauth-settings-architecture.md) | OAuth settings architecture and hybrid system design | Developers |
| [chatkit-integration.md](developer/integration/chatkit-integration.md) | ChatKit module integration | Developers |
| [elementor-widgets.md](developer/architecture/integrations/elementor-widgets.md) | Elementor widget documentation | Users/Devs |
| [jet-engine-rest-routes.md](reference/api/jet-engine-rest-routes.md) | JetEngine REST API reference | Developers |
| [jetengine-api-compatibility.md](developer/architecture/integrations/jetengine-api-compatibility.md) | JetEngine API compatibility layer (v3.3+ support) | Developers |
| [jukebox-integration.md](developer/integration/jukebox-integration.md) | **NEW:** OpenAI Jukebox music generation integration (music with vocals, local installation) | Admins/Devs |

### Remote Client Setup

| Document | Description | Audience |
|----------|-------------|----------|
| [remote-client-quickstart.md](getting-started/quick-starts/remote-client-quickstart.md) | Quick start guide for remote clients | Admins |
| [remote-client-setup.md](getting-started/installation-setup/remote-client-setup.md) | Detailed remote client configuration (14KB) | Admins |
| [cloudflare-tunnel-setup.md](getting-started/installation-setup/cloudflare-tunnel-setup.md) | Cloudflare Tunnel setup for exposing local AI services securely (16KB) | Admins |
| [REMOTE_CLIENT_TESTING_SUMMARY.md](history/2025/summaries/REMOTE_CLIENT_TESTING_SUMMARY.md) | Testing results for remote clients | Developers |
| [lm-studio-testing.md](getting-started/quick-starts/lm-studio-testing.md) | LM Studio specific testing | Developers |

### SaaS Setup (NV oOS Cloud)

| Document | Description | Audience |
|----------|-------------|----------|
| [saas-controller.md](operations/deployment/saas-controller.md) | **NEW (v1.1.16):** SaaS Controller Addon reference — all 11 phases, admin UI, REST API (19 routes), filters, data storage, build instructions | Operators/Devs |
| [SAAS_SETUP_GUIDE.md](operations/deployment/SAAS_SETUP_GUIDE.md) | Industry-standard SaaS install/setup guide for NV oOS Cloud — prerequisites, account provisioning, connect tokens, billing, security, runbook | Operators/Admins |
| [features/nv-cloud.md](features/nv-cloud.md) | NV oOS Cloud feature spec (plugin contract, hooks, constants) | Developers |
| [../addons/cloud-worker/README.md](../addons/cloud-worker/README.md) | Cloudflare Worker source-of-truth (deploy commands, D1 schema) | Operators |

### Security & Authentication

| Document | Description | Audience |
|----------|-------------|----------|
| [mcp-server-authentication.md](reference/api/mcp-server-authentication.md) | Authentication methods and setup (13KB) | Admins/Devs |
| [authentication.md](reference/api/authentication.md) | Authentication overview | Admins |
| [rate-limit-protection.md](features/performance/rate-limit-protection.md) | Rate limiting configuration | Admins |
| [../SECURITY.md](../SECURITY.md) | Security policies and vulnerability reporting | Everyone |

### Compliance Frameworks

| Document | Description | Audience |
|----------|-------------|----------|
| [compliance/README.md](operations/compliance/README.md) | **NEW:** Compliance overview and framework index | Admins/Compliance |
| [compliance/MULTI-FRAMEWORK-COMPLIANCE-SUMMARY.md](operations/compliance/MULTI-FRAMEWORK-COMPLIANCE-SUMMARY.md) | Multi-framework implementation summary with dashboard integration | Admins/Auditors |
| [compliance/iso27001/](operations/compliance/iso27001/) | **100% Compliant** - ISO/IEC 27001:2022 (83 of 83 controls, ~90KB docs) | Admins/Auditors |
| [compliance/soc2/](operations/compliance/soc2/) | **100% Compliant** - SOC 2 Trust Services (54 of 54 criteria) | Admins/Auditors |
| [compliance/hipaa/](operations/compliance/hipaa/) | **98% Compliant** - HIPAA Security Rule (42 of 43 safeguards) | Healthcare/Admins |

**Pro Dashboard:** `wp-admin/admin.php?page=nvoos-pro-dashboard-multi-framework` for real-time compliance scores.

### Mesh Networking

| Document | Description | Audience |
|----------|-------------|----------|
| [mesh-compute-pooling.md](features/federation/mesh-compute-pooling.md) | Mesh compute pooling for anonymous and authenticated users (22KB) | All Users |

### API & Tools Reference

| Document | Description | Audience |
|----------|-------------|----------|
| [rest-api.md](reference/api/rest-api.md) | Complete REST API documentation (15KB) | Developers |
| [tool-reference.md](reference/tools/tool-reference.md) | All 105 built-in tools catalog (24KB) | Users/Devs |
| [tool-grouping.md](reference/tools/tool-grouping.md) | Tool categorization system (WordPress Core, Plugins, External) | Users/Admins |
| [tools-manager.md](admin-guides/tools/tools-manager.md) | Tools Manager admin interface guide | Admins/Users |
| [gemini-api-enhancements.md](reference/api/gemini/gemini-api-enhancements.md) | Gemini API enhancements (list_models, count_tokens, embeddings, streaming) | Developers |
| **[wait-for-user-tool.md](reference/tools/wait-for-user-tool.md)** ⭐ **NEW (v1.1.34)** | **wait_for_user voice tool reference** — no-op tool for silence/noise handling in GPT-Realtime-2 voice sessions, prompt integration, capability requirements | Users/Devs |
| [send-group-email-usage.md](features/tools/communication/send-group-email-usage.md) | Complete usage guide for Send Group Email tool | Users/Devs |
| [tool-image-download.md](developer/tool-development/tool-image-download.md) | Image download tool specifics | Developers |
| **[CRAWL4AI_SERVICE_IMPLEMENTATION.md](features/tools/crawl4ai/CRAWL4AI_SERVICE_IMPLEMENTATION.md)** ⭐ **NEW (Jan 2026)** | **Complete Crawl4AI remote service implementation** - Copy-paste ready Python/FastAPI code, Docker deployment, browser pool management (30KB) | Developers |
| **[CRAWL4AI_SERVICE_REFERENCE.md](features/tools/crawl4ai/CRAWL4AI_SERVICE_REFERENCE.md)** ⭐ **NEW (Jan 2026)** | **Crawl4AI service API reference** - REST endpoints, deployment guides, integration examples, troubleshooting (32KB) | Developers/Admins |
| [CRAWL4AI-JOB-TRACKING.md](features/tools/crawl4ai/CRAWL4AI-JOB-TRACKING.md) | Job tracking enhancement for Crawl4AI (all job types tracked) | Developers |

### Chat Features

| Document | Description | Audience |
|----------|-------------|----------|
| **[SLASH_COMMANDS_GUIDE.md](user-guides/slash-commands/SLASH_COMMANDS_GUIDE.md)** ⭐ **NEW (Feb 2026)** | **Complete slash commands system** - Phase 1 with 8 commands, workflow orchestrator, command chaining, REST API integration (32KB) | Users/Admins |
| **[PRO_TOOLKIT_SLASH_COMMANDS.md](user-guides/slash-commands/PRO_TOOLKIT_SLASH_COMMANDS.md)** ⭐ **NEW (Feb 2026)** | **Pro toolkit slash commands** - Phase 2 with 21 commands across 3 toolkits, 7 automated workflows (47KB) | Users/Admins |
| [CROSS-WIDGET-COMMUNICATION.md](user-guides/chat/CROSS-WIDGET-COMMUNICATION.md) | Load sessions between User Chat History and Chat widgets | Users/Devs |
| [chat-history-persistence.md](user-guides/chat/chat-history-persistence.md) | Chat history persistence system | Users/Devs |
| [chat-history-persistence-quickstart.md](getting-started/quick-starts/chat-history-persistence-quickstart.md) | Quick guide for chat persistence | Users |

### Voice Features ⭐ **NEW (v1.1.34 — June 2026)**

| Document | Description | Audience |
|----------|-------------|----------|
| **[GPT-REALTIME-2-VOICE-MODELS.md](features/voice/gpt-realtime-2-voice-models.md)** ⭐ **NEW (Jun 2026)** | **GPT-Realtime-2 voice models** — GA Realtime API migration, WebRTC transport, Translate + Whisper clients, reasoning effort, structured prompts, PTT mode, admin settings reference | Users/Admins |
| **[features/voice/README.md](features/voice/README.md)** | Voice feature guide index — scope, what belongs/doesn't belong | Admins/Devs |
| **[voice-chat-troubleshooting.md](operations/troubleshooting/chat/voice-chat-troubleshooting.md)** | Voice chat 404 error diagnosis and fixes | All Users |

### Chat Channels & WebChat ⭐ **NEW (Feb 2026)**

| Document | Description | Audience |
|----------|-------------|----------|
| **[CHAT_CHANNELS_TOOLKIT.md](../addons/pro/docs/CHAT_CHANNELS_TOOLKIT.md)** ⭐ **NEW (Feb 2026)** | **Complete chat channels integration** - 21 tools across 6 platforms (Telegram, WhatsApp, Slack, Discord, Teams, Messenger), unified broadcasting (48KB) | Users/Admins |
| **[CHAT_CHANNELS_README.md](../addons/pro/docs/CHAT_CHANNELS_README.md)** ⭐ **NEW (Feb 2026)** | **Chat channels quick start** - Platform setup, example usage, tool list (5KB) | Users |
| **[CHAT_CHANNELS_IMPLEMENTATION_SUMMARY.md](../addons/pro/docs/CHAT_CHANNELS_IMPLEMENTATION_SUMMARY.md)** ⭐ **NEW (Feb 2026)** | **Implementation details** - Architecture, security, testing results (15KB) | Developers |
| **[WEBCHAT_ASSISTANT_ASSIGNMENT.md](../addons/pro/docs/WEBCHAT_ASSISTANT_ASSIGNMENT.md)** ⭐ **NEW (Feb 2026)** | **WebChat rooms setup** - AI assistant assignment, room management, CPT configuration (12KB) | Admins |
| **[WEBCHAT_TROUBLESHOOTING.md](../addons/pro/docs/WEBCHAT_TROUBLESHOOTING.md)** ⭐ **NEW (Feb 2026)** | **WebChat troubleshooting** - Common issues, WebRTC debugging, message persistence (8KB) | Admins/Devs |
| **[WEBCHAT-SELF-HOSTED-SIGNALING.md](../addons/pro/docs/WEBCHAT-SELF-HOSTED-SIGNALING.md)** ⭐ **NEW (Feb 2026)** | **WebRTC signaling** - Self-hosted WordPress REST API signaling implementation (6KB) | Developers |

### Pro Features ⭐ **PRO ADDON**

| Document | Description | Audience |
|----------|-------------|----------|
| **[addons/pro/docs/CRM_TOOLKIT_ENHANCEMENT_PLAN.md](../addons/pro/docs/CRM_TOOLKIT_ENHANCEMENT_PLAN.md)** ⭐ **UPDATED (Jun 2026)** | **CRM Toolkit Enhancement Plan** — Phases A–E complete: Customer CPT (5 tools + Customer 360), Support Ticket module (10 tools + SLA + Zendesk), inbound multichannel (IMAP/SMS/WhatsApp/Gmail), TF-IDF + BM25 relevance search. 89 CRM tools total. | Developers/Admins |
| **[features/pro-schedule-manager.md](features/pro-schedule-manager.md)** ⭐ **NEW (Mar 2026)** | **Pro Schedule Manager** — 5 schedule types (task / workflow / assistant_run / channel_broadcast / workflow_builder), Symfony Cache & Validator, MJML email, ical + CSV export, chart.js sparkline, retry logic, JetEngine CCT history, 6 AI tools, full admin UI | Developers/Admins |
| **[features/healthcare-imaging-viewer.md](features/healthcare-imaging-viewer.md)** ⭐ **NEW (Mar 2026)** | **Healthcare DICOM Imaging Viewer** — Full manager: upload, study browser with search/filter, Cornerstone3D viewer, W/L presets, flip/rotate, AI interpretation, audit log, REST API reference, HIPAA notes | Admins/Clinical Staff |
| [PRO_CPT_OVERVIEW.md](features/pro-cpt/PRO_CPT_OVERVIEW.md) | **NEW:** Events, Quizzes, and Places CPT overview (21 tools) | Users/Admins |
| [telegram-mini-app-templates.md](features/telegram-mini-app-templates.md) | **NEW:** Health & Wellness and Medical Vitals Telegram Mini App templates — member selection, auth flow, role-based access, offline-first sync, custom template API | Developers/Users |
| **[features/media-command-center.md](features/media-command-center.md)** ⭐ **NEW (Jun 2026)** | **Media Command Center** — Top-level NV Media admin menu, templates, presets, blueprints, scheduler. Manages media generation workflows. | Admins/Users |
| **[features/pro-spa-v2.md](features/pro-spa-v2.md)** ⭐ **NEW (Jun 2026)** | **Pro SPA v2** — Next-gen React chat UI with rich markdown rendering, assistant scoping, agent selector. Conversations primary, threads read-only. v2.0.1. | Developers/Admins |
| **[toolkits/ezuite-inventory-sync.md](toolkits/ezuite-inventory-sync.md)** ⭐ **NEW (Jul 2026)** | **EZuite Inventory Sync Pro Toolkit** — ERP-integrated inventory sync: product pull, inventory query, item CRUD, ERP API, CLI commands, field mapping, sync log. | Admins/Devs |
| **[toolkits/flowhub-integration.md](toolkits/flowhub-integration.md)** ⭐ **UPDATED (Jul 2026)** | **FlowHub Integration** — Updated with Remote Sites connection selector, per-connection sync, proxy support, sync log manager. | Admins/Devs |
| **[toolkits/shopify-sync-integration.md](toolkits/shopify-sync-integration.md)** ⭐ **UPDATED (Jul 2026)** | **Shopify Sync Integration** — Updated with Catalog API guard, CCT registration lifecycle, sync log manager. | Admins/Devs |
| **[toolkits/composio-connect.md](toolkits/composio-connect.md)** ⭐ **NEW (Aug 2026)** | **Composio Connect Integration** — 1,000+ third-party apps for assistants via one remote connection: hosted per-user Connect Links (tokens never touch WordPress), 6 `composio_*` tools, trigger webhooks with HMAC verification. | Admins/Devs |
| **[features/sync-log-manager.md](features/sync-log-manager.md)** ⭐ **NEW (Jul 2026)** | **Sync Log Manager** — Unified per-item audit trail across EZuite, FlowHub, and Shopify sync toolkits. Status dashboards, WP-CLI, configurable retention. | Admins/Devs |
| **[features/ralph-loop-orchestration.md](features/ralph-loop-orchestration.md)** ⭐ **NEW (Jul 2026)** | **Ralph Loop CCT Migration & Orchestration** — Circuit breaker pattern, execution logger, CCT migration tools, multi-step workflow orchestration. | Developers |
| **[features/jetbooking-jetappointment.md](features/jetbooking-jetappointment.md)** ⭐ **NEW (Jul 2026)** | **JetBooking/JetAppointment Integration** — 8 new AI tools + 4 enhanced calendar tools for Crocoblock booking/appointment plugins. | Admins/Devs |

**Pro Custom Post Types:**
- **Customers** (5 tools) — Customer CPT with full CRUD, Customer 360 dashboard, lead-to-customer conversion
- **Support Tickets** (10 tools) — Ticket lifecycle, SLA enforcement, AI classification, Zendesk sync
- **Events** (5 tools) - Calendar management, Google Calendar integration
- **Quizzes** (9 tools) - Assessments, grading, analytics, JetEngine CCT
- **Places** (7 tools) - Location management, Google Places API integration

**New Addons (July 2026):**
- **EZuite Inventory Sync** (`addons/pro/includes/tools/erp-ezuite/`) — ERP-integrated inventory sync toolkit bridging EZuite ERP with WooCommerce/WP
- **Ralph Loop Orchestration** — Circuit breaker, execution logger, and CCT migration tools for cross-environment data operations
- **JetBooking/JetAppointment** (`addons/pro/includes/tools/calendar-booking/`) — 8 new AI tools + 4 enhanced calendar tools for Crocoblock plug-ins
- **Sync Log Manager** — Unified per-item audit trail across EZuite, FlowHub, and Shopify sync toolkits

**New Addons (June 2026):**
- **Media Command Center** (`admin.php?page=nv-media`) — Top-level NV Media admin menu with templates, presets, blueprints, and scheduler
- **Pro SPA v2** (`addons/pro-spa-v2/`) — Next-gen React chat SPA with rich markdown rendering, assistant scoping, agent selector, v2.0.1
- **Funiq Bridge** (`addons/funiq-bridge/`) — Payload-to-WordPress bridge with React admin SPA, REST controllers, transformers, post types (Product, Promocode, Promotion), taxonomies (Brand, Category, Color, Status)
- **NV Platform** (`addons/ai-platform/`) — Top-level admin dashboard + CPTs (Project, Resource, Template)

**Standalone Content Graph Plugins:**
- **NVOOS Content Graph** (`plugins/nvoos-content-graph/`) — Visual knowledge graph (Cytoscape.js), 14 graph tools, remote sources, REST API (v1.0.3; renamed from nvoos-graphify)
- **NVOOS Content Graph AI** (`plugins/nvoos-content-graph-ai/`) — AI addon: 13 providers, streaming chat, RAG, embeddings, 14 AI tools (v1.0.2; renamed from nvoos-graphify-ai)
- **NVOOS Content Graph AI Platform** (`plugins/nvoos-content-graph-ai-platform/`) — Platform addon: Agents, A2A, ACP, Blueprints, Federation, Harness, Measurement, Professions, Skills, Slash Commands (v1.0.2; renamed from nvoos-graphify-ai-platform)

**Telegram Mini App Health Templates:**
- **Health & Wellness** (`health_wellness`) – Daily metrics (steps, sleep, hydration, sodium, mood), streak gamification, Chart.js charts, AI coach
- **Medical Vitals** (`medical_vitals`) – Vitals + kidney lab tracking (BP, HR, SpO₂, eGFR, creatinine, BUN, K⁺, Na⁺), 7-day trends, medication dosage, AI doctor assistant

### Performance & Optimization

| Document | Description | Audience |
|----------|-------------|----------|
| [PERFORMANCE-OPTIMIZATION.md](features/performance/PERFORMANCE-OPTIMIZATION.md) | **NEW:** Comprehensive guide to caching system and database optimizations (Phase 1) | Developers/Admins |
| [DYNAMIC-CONFIGURATION-FILTERS.md](developer/architecture/DYNAMIC-CONFIGURATION-FILTERS.md) | WordPress filters for dynamic configuration (18 filters) | Developers |
| [message-bundling-feature.md](user-guides/chat/message-bundling-feature.md) | Client-side message bundling optimization | Developers |
| [high-token-tool-handling.md](features/tools/presets/high-token-tool-handling.md) | Agentic loop token management | Developers |
| [token-counting.md](reference/technical/token-counting.md) | Token counting tool for budget management | Users/Devs |
| [analytics-engine.md](features/analytics/analytics-engine.md) | **NEW:** Analytics Engine for trend analysis, patterns, and anomaly detection (Phase 7) | Developers/Admins |
| [TOKEN-MANAGER-ENHANCEMENT-PLAN.md](features/analytics/TOKEN-MANAGER-ENHANCEMENT-PLAN.md) | Comprehensive enhancement plan for token usage manager (Phases 1-6) | Developers/Stakeholders |
| [PHASE-7-ANALYTICS-PLAN.md](features/analytics/PHASE-7-ANALYTICS-PLAN.md) | **NEW:** Phase 7 plan - Advanced analytics, visualization, and cost tracking | Developers/Stakeholders |
| [QUICK-REFERENCE-TOKEN-ENHANCEMENTS.md](features/memory/QUICK-REFERENCE-TOKEN-ENHANCEMENTS.md) | Quick reference guide for token manager enhancements (Phases 1-6) | All Users |
| [QUICK-REFERENCE-PHASE-7.md](features/analytics/QUICK-REFERENCE-PHASE-7.md) | **NEW:** Quick reference guide for Phase 7 analytics features | All Users |
| [job-notification-system.md](features/async-jobs/job-notification-system.md) | Real-time async job notifications | Developers |
| [chat-performance-optimizations.md](features/chat/chat-performance-optimizations.md) | Complete performance tuning guide | Developers |
| [tpm-limit-validation.md](features/performance/tpm-limit-validation.md) | Token-per-minute limit handling | Developers |
| [tool-llm-sanitization.md](developer/tool-development/tool-llm-sanitization.md) | Tool output sanitization | Developers |

### MCP Protocol

| Document | Description | Audience |
|----------|-------------|----------|
| [mcp-endpoint.md](reference/api/mcp-endpoint.md) | MCP JSON-RPC 2.0 endpoint documentation (2024-11-05 spec) | Developers |
| [MCP-AND-SSE.md](reference/api/MCP-AND-SSE.md) | MCP and SSE protocol details (updated for 2024-11-05) | Developers |
| [mcp-server-authentication.md](reference/api/mcp-server-authentication.md) | Authentication methods with OAuth 2.1 enhancements (13KB) | Admins/Devs |
| [mcp-client-configurations.md](reference/api/mcp-client-configurations.md) | Client configuration guide for MCP 2024-11-05 | Admins |
| [ENABLE-SSE-STREAMING.md](features/streaming/ENABLE-SSE-STREAMING.md) | SSE streaming setup guide | Admins |

### Troubleshooting & Support

| Document | Description | Audience |
|----------|-------------|----------|
| [deployment-troubleshooting.md](getting-started/installation-setup/deployment-troubleshooting.md) | Common deployment issues | Admins |
| [voice-chat-troubleshooting.md](operations/troubleshooting/chat/voice-chat-troubleshooting.md) | **NEW:** Voice chat 404 error diagnosis and fixes | All Users |
| [console-testing.md](getting-started/first-steps/console-testing.md) | **NEW:** Browser console testing utility for chat transcripts API | Developers |
| [CRON_TESTING_GUIDE.md](developer/testing-docs/CRON_TESTING_GUIDE.md) | **NEW:** Complete guide for testing cron jobs and verifying visibility in admin UI | All Users |
| [php-version-compatibility.md](reference/technical/php-version-compatibility.md) | PHP version compatibility and defensive guards | Developers/Admins |
| [multisite-support.md](getting-started/installation-setup/multisite-support.md) | Multisite configuration | Admins |
| [REMAINING_ISSUES.md](history/2025/summaries/REMAINING_ISSUES.md) | Known minor issues | Developers |

---

## 🔧 Development Documentation

### Code Quality & Review

| Document | Description | Audience |
|----------|-------------|----------|
| **[../PHPCS_DOCUMENTATION_INDEX.md](history/archive/2026/fixes/phpcs/PHPCS_DOCUMENTATION_INDEX.md)** | **⭐ NEW (Feb 1, 2026):** Complete PHPCS documentation suite - 7 files covering 667 violations, implementation plan | Developers/QA |
| **[GAP_DOCUMENTATION_REVIEW_SUMMARY.md](history/2026/implementations/GAP_DOCUMENTATION_REVIEW_SUMMARY.md)** | **⭐ NEW (Jan 3, 2026):** Gap documentation review - 100% high-priority completion! Quality: 98/100 | Everyone |
| **[GAP_DOCUMENTATION_STATUS_UPDATE_2026-01-03.md](history/2025/summaries/GAP_DOCUMENTATION_STATUS_UPDATE_2026-01-03.md)** | **NEW (Jan 3, 2026):** Master status update - all 6 gap documents reviewed, phase tracking | Developers/PM |
| **[CODE_REVIEW_2026-01-02.md](history/2025/code-reviews/CODE_REVIEW_2026-01-02.md)** | **NEW (Jan 2, 2026):** Comprehensive code review - historical tool-count verification superseded by Rev 2.0 fact sheet, Grade A- (92/100) | Developers/QA |
| **[CODE_REVIEW_SUMMARY_2026-01-02.md](history/2025/code-reviews/CODE_REVIEW_SUMMARY_2026-01-02.md)** | **NEW (Jan 2, 2026):** Quick summary of January 2 code review findings and actions | Everyone |
| **[ROOT_DIRECTORY_ORGANIZATION_2026-01-02.md](history/2025/documentation/ROOT_DIRECTORY_ORGANIZATION_2026-01-02.md)** | **NEW (Jan 2, 2026):** Root cleanup - moved 8 files to proper docs/ locations | Developers |
| **[GAP_ANALYSIS_EXECUTIVE_SUMMARY.md](history/2025/summaries/GAP_ANALYSIS_EXECUTIVE_SUMMARY.md)** | Executive summary of comprehensive gap analysis (Dec 6, 2025) | Everyone |
| **[PLUGIN_GAP_ANALYSIS.md](history/2025/summaries/PLUGIN_GAP_ANALYSIS.md)** | Full gap analysis - 365 files, 9 categories, 35 gaps identified (Dec 6, 2025) | Developers/QA |
| **[QUICK_WINS_GAP_FIXES.md](history/2025/summaries/QUICK_WINS_GAP_FIXES.md)** | Step-by-step quick fixes with code examples (Dec 6, 2025) | Developers |
| [CODE-REVIEW-MASTER.md](developer/best-practices/CODE-REVIEW-MASTER.md) | Master Code Review - Comprehensive assessment (95/100 score, consolidates 6 reviews) | Developers |
| [archive/](history/archive/README.md) | Historical code reviews (archived for reference) | Developers |
| [SETTINGS_PAGE_CODE_REVIEW.md](history/2025/code-reviews/SETTINGS_PAGE_CODE_REVIEW.md) | Settings page architecture review (debugging-focused) | Developers |
| [ACTION_ITEMS.md](history/2025/summaries/ACTION_ITEMS.md) | Prioritized development tasks (9KB) | Developers |

#### PHPCS Compliance & Fixes ⭐ **NEW (Feb 2026)**

**Complete documentation suite for WordPress Coding Standards (PHPCS) compliance - 667 violations analyzed**

| Document | Description | Size | Audience |
|----------|-------------|------|----------|
| **[../PHPCS_DOCUMENTATION_INDEX.md](history/archive/2026/fixes/phpcs/PHPCS_DOCUMENTATION_INDEX.md)** | Master index for all PHPCS documentation - Start here! | 11 KB | Everyone |
| [../PHPCS_VIOLATIONS_FLOWCHART.md](history/archive/2026/fixes/phpcs/PHPCS_VIOLATIONS_FLOWCHART.md) | Visual decision-making guide with ASCII flowchart | 8.6 KB | Developers |
| [../SAFE_PHPCS_FIX_PLAN.md](history/archive/2026/fixes/phpcs/SAFE_PHPCS_FIX_PLAN.md) | 4-phase implementation plan with examples | 13 KB | Developers |
| [../PHPCS_FIX_QUICK_REFERENCE.md](history/archive/2026/fixes/phpcs/PHPCS_FIX_QUICK_REFERENCE.md) | Quick lookup reference for development | 5.9 KB | Developers |
| [../PHPCS_IGNORE_ANALYSIS.md](history/archive/2026/fixes/phpcs/PHPCS_IGNORE_ANALYSIS.md) | Detailed analysis of 149 phpcs:ignore instances | 76 KB | Developers |
| [PHPCS_IGNORE_REVIEW_SUMMARY.md](history/2026/implementations/PHPCS_IGNORE_REVIEW_SUMMARY.md) | Executive summary of unused parameter analysis | 6.2 KB | Developers/QA |
| [HIGH_PRIORITY_PHPCS_IMPLEMENTATION.md](history/2026/implementations/HIGH_PRIORITY_PHPCS_IMPLEMENTATION.md) | Phase 1 implementation status (4 of 7 complete) | 5.3 KB | Developers |
| [development/PHPCS_FIXES_NEEDED.md](developer/PHPCS_FIXES_NEEDED.md) | Historical record of January 2026 fixes (16 security errors) | 8.7 KB | Developers |

**Key Statistics:**
- 667 total violations analyzed
- 91 violations can be fixed safely (71 low-risk + 20 review-required)
- 127 violations should be suppressed with documentation
- 469 violations are intentional (interface/hook requirements)
- Phase 1 implementation: ✅ Complete (file upload security, privacy compliance verified)
- January 2026 fixes: ✅ Complete (16 critical security errors resolved)

---

### Testing & Code Coverage

| Document | Description | Audience |
|----------|-------------|----------|
| **[CODE_COVERAGE_DASHBOARD.md](developer/testing-docs/CODE_COVERAGE_DASHBOARD.md)** | **⭐ NEW (Jan 3, 2026):** Code coverage dashboard with Codecov integration, auto-reporting in CI/CD | Developers/QA |
| [TESTING_AND_QUALITY_REPORT.md](developer/testing-docs/TESTING_AND_QUALITY_REPORT.md) | Comprehensive testing analysis - 2,106 tests, 73.4% pass rate, code quality metrics | Developers/QA |
| [CRON_TESTING_GUIDE.md](developer/testing-docs/CRON_TESTING_GUIDE.md) | Complete guide for testing cron jobs and verifying visibility in admin UI | All Users |

### Technical Documentation

| Document | Description | Audience |
|----------|-------------|----------|
| **[ADR_001_module_boundaries.md](project/architecture-decisions/ADR_001_module_boundaries.md)** | **⭐ NEW (Mar 2026):** Architecture Decision Record — four-layer module boundaries, interface catalogue, enforcement rules | Developers |
| **[BUILD_MATRIX.md](project/releases/BUILD_MATRIX.md)** | **⭐ NEW (Mar 2026):** Complete build script reference — every `npm run build:*` script, its config file, output, and when to run it | Developers |
| [gmail-oauth-fix-summary.md](history/2026/fixes/gmail-oauth-fix-summary.md) | Gmail OAuth integration fix (400 Bad Request) | Developers/Admins |
| [OPENAI-STABILIZATION.md](features/ai-providers/openai/OPENAI-STABILIZATION.md) | OpenAI integration stability (12KB) | Developers |
| [TRANSCRIPT_RECONSTRUCTION_FIX.md](history/2025/fixes/chat/TRANSCRIPT_RECONSTRUCTION_FIX.md) | Transcript reconstruction fix | Developers |
| [GET_OPEN_METEO_FIX.md](history/2026/fixes/GET_OPEN_METEO_FIX.md) | Weather forecast chart iframe rendering fix | Developers |
| [BEFORE_AFTER_COMPARISON.md](history/2026/fixes/BEFORE_AFTER_COMPARISON.md) | Visual comparison of get_open_meteo_forecast chart rendering fix | Developers |
| [CHART_BUBBLE_WIDTH_FIX.md](history/2026/fixes/CHART_BUBBLE_WIDTH_FIX.md) | CSS fix for chart bubble width display | Developers |
| [CHART_WIDTH_FIX_SUMMARY.md](history/2026/fixes/CHART_WIDTH_FIX_SUMMARY.md) | Summary of chart width-related fixes | Developers |
| [CHART_FIX_TESTING.md](history/2026/fixes/CHART_FIX_TESTING.md) | Comprehensive testing guide for chart fixes | Developers/QA |
| [IMPLEMENTATION_SUMMARY_GET_OPEN_METEO.md](history/2026/implementation-summaries/IMPLEMENTATION_SUMMARY_GET_OPEN_METEO.md) | Implementation summary for weather forecast fix | Developers |
| [PR_SUMMARY_GET_OPEN_METEO.md](history/2025/PR_SUMMARY_GET_OPEN_METEO.md) | PR summary for weather forecast iframe rendering fix | Developers |

---

## 📊 Documentation Statistics

### Coverage
- **Total Documentation Files:** 659+ files (654+ in docs/, 5 in root)
- **Total Documentation Size:** ~408KB+
- **Main README Size:** 1,400+ lines
- **Average Doc Size:** ~8.8KB

### Root Directory (Cleaned January 6, 2026)
Essential files only (reduced from 30 to 5 files):
1. README.md - Main plugin documentation
2. CHANGELOG.md - Version history
3. CONTRIBUTING.md - Contributor guidelines
4. SECURITY.md - Security policy
5. BUILD.md - Build instructions

**Note:** readme.txt is in root for WordPress.org, and tool-status.txt has been moved to docs/ for better organization.

### Categories
- **Setup & Installation:** 4 documents
- **Architecture & Design:** 6 documents
- **Integration Guides:** 4 documents
- **Security & Auth:** 4 documents
- **API & Tools:** 4 documents
- **Performance & Optimization:** 6 documents
- **MCP Protocol:** 3 documents
- **Development:** 9 documents (updated with testing section)
- **Troubleshooting:** 4 documents
- **Technical Details:** 2 documents

### Completeness Score (Updated January 3, 2026)
- ✅ **User Documentation:** 90% - Excellent coverage
- ✅ **Developer Documentation:** 98% - Comprehensive (up from 95%)
- ✅ **Testing Documentation:** 90% - Very Good (new category)
- ✅ **API Documentation:** 85% - Very good
- ✅ **Security Documentation:** 100% - Complete (up from 90%)
- ⚠️ **Video/Visual Guides:** 0% - Opportunity for improvement

### Quality Metrics (January 2026)
- **Overall Quality Score:** 98/100 (up from 95/100)
- **Documentation Grade:** A+ (up from A)
- **Gap Completion:** 100% high-priority (10 of 10 items)
- **Production Readiness:** 98/100 ✅ Approved

---

## 🎯 Documentation Recommendations

### Immediate Priorities (January 2026 Status)
1. ✅ Create this documentation index (completed)
2. ✅ Add quick reference card for common tasks (completed)
3. ✅ Complete code coverage dashboard (completed January 3, 2026)
4. ✅ Review and update all gap documentation (completed January 3, 2026)
5. ✅ Organize root directory (completed January 2, 2026)
6. [ ] Create troubleshooting flowcharts
7. [ ] Add video walkthroughs for setup

### Short-term Improvements
1. [ ] Add more code examples to tool documentation
2. [ ] Create architecture diagrams
3. [ ] Expand troubleshooting scenarios
4. [ ] Add performance tuning guide
5. [ ] Complete end-to-end test suite (10-13 hours planned)
6. [ ] Complete parameter documentation (2-3 hours planned)

### Long-term Goals
1. [ ] Create interactive documentation site
2. [ ] Add video tutorials
3. [ ] Create plugin showcase examples
4. [ ] Build community wiki
5. [ ] Implement Gemini Phase 2 features (22-28 hours, Q1 2026)
6. [ ] Advanced PM features for v2.0.0 (30-40 hours, Q3-Q4 2026)

---

## 📝 Contributing to Documentation

### How to Update Documentation
1. Follow the WordPress documentation standards
2. Use clear, concise language
3. Include code examples where appropriate
4. Update this index when adding new documents
5. Keep documentation synchronized with code changes

### Documentation Style Guide
- Use Markdown formatting
- Include table of contents for documents >100 lines
- Add "Last Updated" dates to all documents
- Use consistent heading hierarchy
- Include code examples in fenced blocks with language tags

### Review Process
1. Update documentation with code changes
2. Review for accuracy and clarity
3. Check all internal links
4. Update documentation index
5. Submit with pull request

---

## 🔗 External Resources

### WordPress Development
- [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/)
- [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/)
- [WordPress REST API Handbook](https://developer.wordpress.org/rest-api/)

### AI & MCP Resources
- [OpenAI API Documentation](https://platform.openai.com/docs)
- [Model Context Protocol](https://modelcontextprotocol.io/)
- [Claude Desktop Documentation](https://docs.anthropic.com/)

### Plugin Dependencies
- [JetEngine Documentation](https://crocoblock.com/knowledge-base/jetengine/)
- [Elementor](https://be.elementor.com/visit/?bta=229888&brand=elementor)
- [Elementor Developer Documentation](https://developers.elementor.com/)
- [WooCommerce Documentation](https://woocommerce.com/documentation/)

---

## 📞 Support & Community

### Getting Help
1. Review relevant documentation above
2. Check [deployment-troubleshooting.md](getting-started/installation-setup/deployment-troubleshooting.md)
3. Search existing GitHub issues
4. Create new GitHub issue with details

### Contributing
1. Read [../CONTRIBUTING.md](../CONTRIBUTING.md)
2. Review code quality guidelines in [CODE-REVIEW-MASTER.md](developer/best-practices/CODE-REVIEW-MASTER.md)
3. Follow security practices in [../SECURITY.md](../SECURITY.md)
4. Submit pull requests with documentation updates

---

**Maintained by:** NV Digital Solutions  
**Documentation Repository:** https://github.com/nvdigitalsolutions/mcp-ai-wpoos  
**License:** GPLv3 or later
