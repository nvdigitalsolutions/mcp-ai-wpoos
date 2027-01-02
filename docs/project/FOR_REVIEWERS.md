# NV oOS — Reviewer Onboarding

> **Target audience:** External reviewers, auditors, security researchers, and Codeable experts evaluating this plugin.
> **Goal:** Answer every common question within the first 10 minutes of looking at the repo.

---

## 1. What is this project? (TL;DR)

NV oOS (Open Operator System) is a WordPress plugin that turns a WordPress site into an AI-powered assistant. It connects to 19 language-model providers (OpenAI, Gemini, Anthropic, DeepSeek, OpenRouter, Baseten, Kimi, Z.AI, DigitalOcean, NVIDIA NIM, Cloudflare, Hugging Face, LM Studio, Ollama, Unsloth, Azure, TypeSafe Jev, plus local WebLLM + embedded engines) and exposes ~1,899 tools the AI can use — everything from creating posts to managing WooCommerce products to running shell commands (gated behind an opt-in constant).

Architecturally, the project has undergone a major framework extraction: the AI orchestration engine (`lib/core/`) is now a framework-agnostic Hexagonal Architecture package (`nvoos/core`) with 32 domain contracts, 21 WordPress adapters, and 109+ migrated tools. The plugin also includes the **OKF v0.1** (Open Knowledge Format) engine for curated deterministic knowledge, and the **Meta-Harness** trace optimization system.

The repo is a **monorepo** containing:
- The **base plugin** (GPLv3, ships to WordPress.org) — `mcp-ai-wpoos.php` + `includes/`
- A **Pro addon** (commercial/proprietary) — `addons/pro/`
- **33 additional addons** (various licenses) — `addons/*/` (including Docs Hub v0.17.2, Media Studio v1.0.3, Fleet Operator v1.1.0, Media Worker v3.7.0, MCP Gateway v0.6.0, Checkout API v0.1.2)
- The **extracted AI engine** (framework-agnostic, Hexagonal Architecture) — `lib/core/`
- A **standalone Core plugin** (lightweight MCP server, v1.0.0) — `core/`
- A **Cloudflare Worker** (SaaS backend, not a WP plugin) — `addons/cloud-worker/`

**Current version:** 1.2.45 (January 2027)
**New in 1.2.45 (#9223–#9251):** **Profile explorer opt-in 3D view + focal navigation** (Proposal 236/237) — lazily loaded `three` 0.188 + `3d-force-graph` 1.82 (~241 kB gzip chunk, WebGL fallback, `dim=3d`), z wing floors, camera controls, screen-space label LOD, second-click grab mode, orbit re-aim on drop, fixed 3D Spread slider, drawer focal actions + keyboard table route, 120 ms time-machine throttle; default Everything view = Clusters + colour by type. **Content Graph 1.1.0 → 1.3.1** (Proposal 238) — label LOD (1.2.0), opt-in 3D lens + accessible Node list table view (1.3.0), tracked vendor bundle + screenshots + 65-check build gate + `sync3D()` throttle (1.3.1), 172 → 0 PCP warnings. **Forge Bridge 0.9.0 → 0.9.1** — 26 → 0 PCP warnings, WordPress floor 6.2. **npm alpha.6** — 21 packages synced to `0.1.0-alpha.6`. **Proposals 237/238** added; skills updated (content-graph-spa, git-ops, updates, wporg-submission, wp-security-audit). Counts: tools **~1,899 (~413 base + ~1,486 Pro; unchanged)**, chat providers 19, addons 37, packages 30, security classes 13, base REST controllers 37, coding-time skills 103; catalog 2026.12.20 (266 models, 18 catalog providers); sub-projects content-graph 1.3.1, forge-bridge 0.9.1.
**New in 1.2.44 (#9198–#9217):** **Profile living knowledge graph** (Proposal 236, #9206/#9210/#9212/#9213/#9215/#9216) — new MIT example `examples/nvoos-profile-graph` (0.1.0): one read-only generator reads NV oOS repo facts into `graph.json` → date-versioned README constellation SVG + OG card, a Vite + Cytoscape.js explorer deployed to GitHub Pages (teal dark theme, relationship filters, four layouts, spread/node-size sliders, label modes, deep links, wing/room grouping, evidence-only toolkit/proposal/skill cross-links), a generated request-flow SVG, and OKF/JSON/CSV/GraphML exports; a `nvoos-release` `repository_dispatch` wakes the rebuild on release. **Pro meta sanitization fixed** — the JetEngine meta helper protects arrays/objects (17 array + 5 object keys, typed sanitizers + REST schemas, #9207) and the records REST controller registers `sanitize_meta_number()` instead of raw `floatval()` (#9211). **OKF `regenerate_index()` rescans** via `browse( $path, $fresh )` (#9214). **npm advisories** — ws 8.23.4, js-yaml 4.3.3, glob 15.0.20 (33 alerts, #9202); actionlint computes PR changes from git (#9200); 29 PHPCompatibility false positives silenced + `CredentialTest` time-bomb fixed (#9209); mirror syncs stop force-moving published tags (#9204) and 21 mirror READMEs gain visuals (#9201/#9203); `ARCHITECTURE.md` reconciled (#9198); 12 skills updated in-window and the two over-size skills split. Counts: tools **~1,899 (~413 base + ~1,486 Pro; unchanged)**, chat providers 19, addons 37, packages 30, security classes 13, base REST controllers 37, coding-time skills 103; catalog 2026.12.20 (266 models, 18 catalog providers); examples +1.
**New in 1.2.42 (#9116–#9153):** **Architectural Design 3D/BIM + Blender bridge** (Proposal 233, Track A, #9138) — 8 Pro `arch_*` tools with a pure-PHP glTF fallback, `mcp_ai_arch_scene`/`arch_job` CPTs, optional `addons/blender-worker` sidecar, default-OFF `blender_3d` MCP tool group. **Video Production AI-generation depth** (Proposal 233, Track B, #9138) — 7 Pro `video_*` tools, shot-list/storyboard/timeline CPTs, media-worker assemble/caption routes. **Astro Forge visual-parity loop** (Proposal 230, #9134/#9142/#9146) — visual contract + dependency-free SSIM, per-page parity contracts, design↔build class-set diff, NUGL parity close-out. **Laravel estate multi-channel messaging** (#9149–#9153) — `whatsapp`/`brevo`/`notify_lk` connection types, channel-agnostic send layer, WhatsApp inbound webhook. **BOLA fix** (#9127) on `embedded-client-config`/`vector-store-preload`; remaining sites tracked in #9128. **wp.org plugin commerce + MCP parity** (Proposal 232, #9135) — Content Graph 1.1.0, Design System 1.0.3, Forge Bridge 0.9.0, Media Studio 1.0.3; `nvoos/wifi` proprietary. Counts: tools **~1,899 (~413 base + ~1,486 Pro; +15 Pro)**, chat providers 19, addons **37** (new blender-worker 0.1.0), packages 30, security classes 13, base REST controllers 37, coding-time skills 103; catalog 2026.12.20 (266 models, 18 catalog providers).
**New in 1.2.41 (#9100–#9113):** **Content Graph 1.0.14 continuous lens exploration** (Proposal 231, #9108/#9111) — six additive, opt-in explorer capabilities (lens mode, depth-field focus, view presets, basis chips, cluster level-of-detail, auto-pilot tour); two Proposal 065 npm packages (`nvoos-graph-theme`, `nvoos-content-graph-client` 1.1.0). **ShedCloud client-app tier** (Proposal 200, #9104) — new `addons/shed-client` 0.1.0-alpha.1 + `examples/nvoos-shed-pilot`; **MCP Gateway** tool-prefix validation (Proposal 225). **`research_product`** gpt-6 `max_completion_tokens` 400 fix (#9102). Twelve npm advisories patched (#9107/#9112/#9113). Media Studio Live Preview blueprint + NV Digital palette (#9109/#9110); WooCommerce `set_id()` trap docs (#9103). Three new skills (`design-stitch-design-framework`, `hermes-mcp-orchestration`, `hermes-bmad-context`) + a skill placement guard. Counts: tools **~1,884 (~413 base + ~1,471 Pro; unchanged)**, chat providers 19, addons **36** (new shed-client 0.1.0-alpha.1; content-graph 1.0.14), packages 30, security classes 13, base REST controllers 37, coding-time skills 103; catalog 2026.12.20 (266 models, 18 catalog providers).
**New in 1.2.40 (#9079–#9097):** **Robotics Mathematics Pro Toolkit** (Proposal 220, #9090) — 18 deterministic `robo_math_*` Pro tools (rotations, transforms, forward/inverse kinematics, Jacobian, workspace, triangulation, LiDAR-to-points, sensor fusion, Kalman filter, path/obstacle/trajectory planning, PID step, simulate-step-response, RL policy evaluation, reward aggregation, deterministic SVG plot) gated by `enable_robotics_math_toolkit`, pure-PHP, advisory/off-robot, REP 103, 20-fixture oracle catalog. New **Python media-worker sidecar** (`addons/media-worker-py` 0.1.0 — 2D geometry, CRS, barcode decode, audio analysis/metadata). **Fleet Operator** operator MCP loop unblocked + **NV oOS WebUI bundle** (`extensions/nv-oos-webui-ops`); **Docs Hub 0.17.1 → 0.17.2** (directory links resolve to their landing page); **dictation app** Unsloth Stage-2 provider, app 0.6.0. Counts: tools **~1,884 (~413 base + ~1,471 Pro; +18 Pro)**, chat providers 19, addons **35** (Docs Hub 0.17.2, new media-worker-py 0.1.0), packages 28, security classes 13, base REST controllers 37, coding-time skills 100; catalog 2026.12.20 (266 models, 18 catalog providers).
**New in 1.2.39 (#9042–#9077):** **December 20, 2026 model catalog refresh (`2026.12.20`, #9054)** — 266 models across 18 catalog providers (new `gpt-6.3-astra`, `gemini-helium`, `gemini-live-1`/`-duplex-1`, `gemini-transcribe-1`/`-live-1`, `gemini-decision-1`/`-2`, `gemini-nano-banana-3`; the `gpt-5` family and `gemini-4-argon` retired with migration entries), plus a new optional `modality` field for the 19 non-chat entries with chat-only `get_models_by_provider()`. **MCP Gateway 0.6.0** (Proposal 215: route-ladder failover, circuit breaker, `GET /admin/route`, `GATEWAY_ADMIN_TOKEN_PREVIOUS`). **Docs Hub 0.13.0 → 0.17.1** (sidebar folder tree, design-system branding, lint accuracy, broken-link filter, react-markdown v10 callout and inline-code fix). **Astro Forge** Proposal 216 site MCP operator controls (tool allowlist, kill switch, Connect AI menu) and publication-gate triage; **dictation app** Stage-2 provider chain; learning-repo patterns add storefront cart math, ECA accessibility, cart UI states and the `misk-example` NDS theme; `bin/check-content-html.php` added. Counts: tools ~1,866 (~413 base + ~1,453 Pro; unchanged), chat providers 19, addons 34 (Docs Hub 0.17.1, MCP Gateway 0.6.0), packages 28, security classes 13, base REST controllers 37, coding-time skills 100; catalog 2026.12.20 (266 models, 18 catalog providers).
**New in 1.2.38 (#9029–#9039):** **Unsloth joins as the 19th chat provider (Proposal 213 — local OpenAI-compatible server, API key required, `enable_tools: false`, runtime-discovered models)** across the router, model config, admin settings/AJAX, embedded addon backend registry, Pro inference-backend selector, `lib/core` and the Laravel/Craft/WordPress `SettingsStore` maps. **Docs Hub 0.13.0** ships knowledge-base parity (Proposal 212: app-shell routing + SEO/JSON-LD, `llms.txt` + Docs MCP + Markdown export, privacy-first analytics/feedback, opt-in Ask AI assistant, wp-admin docs editor, opt-in GitHub PR authoring). **Graphic Editor Plus `add_logo`** gains the content-aware 25-box placement grid, busyness-driven size ladder, brand-hierarchy `logo_role`, anchor policy + `logo_allowed_anchors`, and solid-patch rescue + co-brand separation. **Media Studio 1.0.2** clears the wp.org review findings; **Vite and semver** advisories are patched (three `glob` alerts remain open in #8866). Counts: tools ~1,866 (~413 base + ~1,453 Pro; unchanged), chat providers 19, addons 34 (Docs Hub 0.13.0, Media Studio 1.0.2), packages 28, security classes 13, base REST controllers 37, coding-time skills 100; catalog 2026.12.07 unchanged (18 catalog providers, 19 chat providers with Unsloth).
**New in 1.2.37 (#8995–#9027):** **Two new Pro toolkits** — **Robotics Training** (Proposal 210: 24 `robotics_*` tools gated by `enable_robotics_training_toolkit`, Team Academy + the off-robot read-only Robot Companion under `enable_robot_companion`) and **Flowhub Order Ahead** (Proposal 211: 5 `flowhub_*` tools, OAuth2/Auth0 client, signed postback REST controller, WP-CLI). **ACP sessions become durable** on both hosts (`{prefix}mcp_ai_acp_sessions` with 30-day TTL, transcript projection into JetEngine `ai_chat_transcripts`, hourly reconcile, privacy export/erase; Laravel `DatabaseAcpSessionStore` and reconcile/prune commands) and `@nvdigitalsolutions/nvoos-acp` ships 0.1.3 (OIDC publishing, bare commands, non-stdio skipped). **MCP Gateway 0.5.1** adds per-user OAuth site binding, `GATEWAY_OAUTH_PUBLIC_SITES`, tool titles and an OAuth-first landing page; **Claude Gateway Plugin 0.1.4** scrubs the directory text scan. Proprietary licensing is documented as source-available with Complete Console third-party notices; `graphic_editor_plus` gains vision-aware logo placement; Media Studio ships a clean wp.org ZIP behind the PCP matrix; Content Graph 1.0.13 fixes Related Content. Counts: tools ~1,866 (~413 base + ~1,453 Pro; +29 Pro), addons 34 (MCP Gateway 0.5.1, Claude Gateway Plugin 0.1.4), packages 28 (`nvoos-acp` 0.1.3), security classes 13, base REST controllers 37, coding-time skills 100 (new `flowhub-order-ahead`); catalog 2026.12.07 unchanged.
**New in 1.2.36 (#8962–#8993):** **ACP v1 registry agent and dual-host bridge** — the MIT zero-dependency `@nvdigitalsolutions/nvoos-acp` 0.1.0 stdio adapter (registry id `nv-oos`) lets Zed/JetBrains/any ACP client drive an assistant on WordPress or Laravel; the ACP core (protocol, sessions, chat bridge, approval broker) moves into `lib/core`, WordPress mounts `/wp-json/mcp-ai/v1/acp` (`POST /acp`, `/acp/prompt` SSE, `/acp/permission`, reserved `/acp/tool-result`, deprecated `/acp/sse` 410) behind `enable_acp_server` (404 when off; PHP 8.2+ and `lib/core` required; guest tokens rejected), Laravel mirrors `/api/v1/acp*`, and `/.well-known/ai-peer` advertises the bridge. **Bootstrap autoload** skips classmap-resolvable guarded requires and lazy-loads the Pro vendor autoloader through a prefix-scoped shim. **MCP Gateway 0.4.0** negotiates MCP `2025-11-25`, answers SSE `GET /mcp` with 405, validates `MCP-Protocol-Version`, logs labels/fingerprints instead of raw keys, and accepts Cloudflare Access JWTs (fail-closed, origin-bypass guard); **Claude Gateway Plugin 0.1.3** cleans manifest/icon metadata. **Forge Bridge 0.8.0** adds cannabis licence verification, team invitations/appeals, brand link queue/matcher and read-only listing REST meta; **Fleet Operator 1.1.0** adds Claude Code and Codex client configs; **Astro Forge** defaults the managed proxy to the record origin, prerenders via a `src/pages` walk, probes ports before binding, returns an SVG placeholder for HTML-fallback media, emits Pagefind facets and adds `forge gate-install`/`forge gate-link`. **Fixes:** the legacy cron migration no longer skips later `plugins_loaded` priorities (transcript retention init), and transcript retention loads with the transcript chain. Counts: tools ~1,837 (~413 base + ~1,424 Pro, unchanged), addons 34 (Fleet Operator 1.1.0, MCP Gateway 0.4.0, Claude Gateway Plugin 0.1.3; forge-bridge 0.8.0), packages 28 (`nvoos-acp` 0.1.0), security classes 13, base REST controllers 37, coding-time skills 99; catalog 2026.12.07 unchanged.
**In 1.2.35 (#8947–#8959):** **Forge Bridge 0.7.0 adds claimable listings and owner accounts** — passwordless owner sign-in (`/auth/request-code` → `/auth/exchange`, a revocable portal token stored hashed with a 7-day TTL, throttled per IP and per address), `/claims/*` for create, verify by email/phone/DNS, dispute, transfer and accept, allowlisted `/listings/{key}` reads and patches with field-level pending diffs and approve/reject moderation, `/listings/{key}/managers`, and a **data-layer write guard** funnelling every write through `wp_insert_post_data` and the post-meta filters so a form, AJAX handler or integration cannot edit a claimed listing behind the checks. The same window carries two chat-client bugs and two security defects where the plugin **reported protection it did not have**. **AI-safety enforcement**: `WP_MCP_AI_AI_Safety_Guard` reads `enable_prompt_injection_detector`, `prompt_injection_sensitivity`, `prompt_injection_mode`, `enable_pii_filter`, `pii_filter_patterns`, `pii_filter_side` and `pii_filter_mode` on the WordPress chat path — they were declared, validated, scored by `WP_MCP_AI_Security_Posture` and cited as OWASP A03 / SOC 2 CC6.6 evidence, yet only the Laravel adapter consumed them. Screening vetoes at `wp_mcp_ai_pre_chat_message`, request redaction **transforms** at `wp_mcp_ai_chat_messages` (a veto hook cannot rewrite its value), response handling runs at `wp_mcp_ai_pre_response_render`; the system prompt is never scrubbed. **`pii_filter_side` now defaults to `request`** because response scrubbing cannot distinguish a visitor's card number from the business's own support address. **Guest rate limiting** keys through `wp_mcp_ai_get_client_ip()` and honours `rate_limit_by` (`user_id` / `ip` / `both`), so a CDN edge no longer collapses every visitor into one bucket; `wp_mcp_ai_trusted_proxies` is required behind Cloudflare. **`{session_id}`** survives `esc_url_raw()` (every reply used to 401 on a literal `session_id` path) and **`chat_theme`** reaches the browser with precedence visitor choice → site setting → OS (default `light` → `auto`). `wp_mcp_ai_prompt_injection_detected` has one contract, `($detection_result, $text, $assistant_id)`. Counts: tools ~1,837 (~413 base + ~1,424 Pro, unchanged), addons 34 (Media Studio 1.0.1), security classes 13, base REST controllers 37, coding-time skills 99; catalog 2026.12.07 unchanged.
**In 1.2.34 (#8896–#8933):** **v2 onboarding is the default first run** (Proposal 197) — Site Brief, recommendation, Cloud/BYOK connection, cost consent and caps, eight-pillar verification, first win, and five presets that configure assistants, tools, models, memory, the OKF pack and cost caps; the legacy wizard stays behind `WP_MCP_AI_ONBOARDING_V1`. **CRM communications intelligence** (Proposal 194, P1/P2) adds DND v2 (absent row = clear), typed associations, a tag registry, sending identity/reputation, workflow wait/re-entry, lost-reason/speed-to-lead and bot-persona/NPS primitives. **Workspace snapshot export/import** adds a secret-redacted schema-1 bundle, dry-run planner, WordPress/Laravel stores, a Pro console Workspace tab and **four Pro tools** (`manage_crm_dnd`, `manage_crm_association`, `export_workspace_snapshot`, `import_workspace_snapshot`). **Astro Forge** renders legacy TagDiv/WPBakery shortcodes as semantic HTML, hardens Photon/media caps, adds `scale_reference`, and ships Forge Bridge 0.6.1 management-probe exemption; Media Studio 1.0.0 gains a public mirror. **Runtime trust & evaluation hardening** (Proposal 198, #8933) adds response-confidence extractors and isotonic calibration, dataset contracts and eval evidence, PSI/KSWIN/Page-Hinkley drift plus the degradation suite, trust quarantine, router weights/regret and semantic rulers — all off by default, with `ml_train` gaining `metric_baseline`/`degradation` and Epic 8 parked at its data gate. Fixes: onboarding form wipe/rollback reset, the `CampaignStoreInterface` autoload fatal, DND missing-record semantics, management-health headers after output. Counts: tools ~1,837 (~413 base + ~1,424 Pro), addons 34, security classes 12, base REST controllers 37, coding-time skills 98; catalog 2026.12.07 unchanged.
**In 1.2.33 (#8871–#8894 + the CRM loops):** the **CRM workspace** lands on both runtimes — a tabbed Contacts/Companies/Deals/Inbox/Segments/Campaigns/Insights/Records surface in the WP admin SPA and the Complete Console, Contact 360, a six-metric home cockpit, a drag/keyboard pipeline board and a campaign wizard; the Laravel runtime serves `/api/v1/crm/*` with the stage ledger, timeline, attribution, pipeline summary, inbox read model and per-estate tenant scoping. **+5 Pro** (`get_contact_timeline`, `get_crm_attribution`, `manage_crm_segment`, `manage_crm_campaign`, `get_crm_campaign_performance`); the CRM support layer loads before `init`. **Laravel toolkit parity** closes `email-marketing` 7/7, `project-management` 19/19 and `places` 11/13. **Media Studio 1.0.0** ships standalone WordPress.org packaging; **MCP Gateway 0.3.4** publishes a read-only demo key; the licence scope preface is restored in `LICENSE`. Counts: tools ~1,833 (~413 base + ~1,420 Pro), addons 34, security classes 12, base REST controllers 37, coding-time skills 98; catalog 2026.12.07 unchanged.
**In 1.2.32 (#8813–#8870):** **Canvas Studio** (media-studio 0.8.0), **Nano Banana 3** and five base image tools, two OKF tools and two POD Pro tools, the SPDX licence-boundary hardening, and the post-catch-up window (Turnstile pin, page-header type scale, publish-guard variations, dependency bumps).
**In 1.2.31 (#8791–#8809 + the seeder hardening):** default-data seeding is now **one-shot, locked and idempotent** — `WP_MCP_AI_Seed_Guard` takes an atomic lock, re-reads through the `notoptions` cache, marks a versioned gate, caps inserts at `expected_count + 10%`, and `Team_Repository::save()` upserts by slug, so a retry cannot duplicate rows. **Proposal 191** adds the CRM business profile and import gate (**+2 Pro**: `get_business_profile`, `update_business_profile`), the Astro Bridge maps WooCommerce 11 cart/checkout (1.3.2), the Astro Forge adds cache/prewarm hardening and a media-manifest stage, dead activity logging routes through the logger, minimatch moves to 11.0.10, and 56 accidentally committed temporary bridge-package files are removed. Counts: tools ~1,819 (~406 base + ~1,413 Pro), addons 34, security classes 12, base REST controllers 37, coding-time skills 98; catalog 2026.12.07 unchanged.
**In 1.2.30 (#8677–#8789):** the **Frappe product suite** (Proposal 189 — a shared `lib/core` client over Frappe 16's MCP server with a REST fallback and **46 new base tools**, all registered only when `lib/core` is present), the **OpenAI-compatible facade** (Proposal 190 — both hosts, live streaming, guest tokens rejected, a v1.0.1 contract) plus the Frappe Flow LiteLLM provider, the **native Frappe bridge + bench gate** (Proposal 187), Print-on-demand/Printful, server-rendered variant PDPs, the **F&B reservations MVP** (+2 Pro), managed-site `/mcp`/availability/invoices, **Complete Console** route/accessibility/budget gates, and the **December 2026 model catalog** (2026.12.07, 262 models / 18 providers).
**Tested up to:** WordPress 6.10
**Total PHP files:** ~8,200 (base + pro + addons + lib/core; excl. vendor/node_modules)
**Total tools:** ~1,899 (~413 base + ~1,486 Pro; live count via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative)

---

## 2. Quick Answers to Common Questions

| Question | Answer |
|---|---|
| Is this your first WordPress plugin? | Yes |
| Was this written by AI? | Heavily. Multi-agent pipeline with human review. See [AI-Assisted Development](../developer/AI_ASSISTED_DEVELOPMENT.md). |
| Is it safe to run on production? | The base plugin passes all WP.org guidelines. The April 2026 security audit found 0 Critical, 5 High (3 Fixed, 2 Partially Fixed — both in addons). May–June 2026 hardening resolved 1 Critical + 5 Warnings. July–August 2026 Phase 3 hardening added 10 security classes, CORS posture, error-verbosity control, auth brute-force detection, and asset-fingerprinting prevention. See [Security Posture](../operations/security/SECURITY_POSTURE.md). |
| What PHP version is required? | **Base: 8.1+** · **Pro addon: 8.2+** (raised from 8.1 in 1.2.43 for TCPDF 7 and the composer audit fixes) · **lib/core: 8.2+** |
| What WP version? | 6.0+, tested up to 6.10 |
| Is there a Pro/freemium model? | Yes. Base is fully functional GPLv3. Pro addon adds ~1,486 advanced tools (commercial license). Base never gates features behind a license check. |
| Was it rejected from WordPress.org? | Yes — the 90-day window expired before all fixes were completed. All rejection reasons are now resolved. See [Compliance Traceability](../operations/compliance/TRACEABILITY.md). |
| Can it be resubmitted to .org? | Possibly, but the window has closed. The author is seeking professional review before deciding next steps. |

---

## 3. Repository Map (What Matters for Review)

### Base plugin (critical path — this is what .org would review)
```text
mcp-ai-wpoos.php              ← Main entry point (v1.2.36)
includes/                     ← 1,060 PHP files
├── class-wp-mcp-ai-plugin.php ← Kernel / DI container / singleton
├── class-wp-mcp-ai-rest.php   ← REST route registration (151 calls, 37 files)
├── class-wp-mcp-ai-tool-registry.php ← Central tool registry
├── tools/                     ← ~413 base tool classes (~1,866 total registered through the singleton registry)
├── admin/                     ← Admin UI, settings, dashboards
├── rest/                      ← REST controllers (chat, MCP, webhooks)
├── assistants/                ← Assistant CPT & CCT management
├── bootstrap/                 ← Constants, helpers, lifecycle
├── agents/                    ← Agent skills & registration
├── security/                  ← 13 security classes (request guard, posture, AI safety guard, destructive ops gate, URL guard, concurrency guard, cost tracker, API key store, CSP headers, audit logger, load guard, read-only profile gate, CORS guard)
├── okf/                       ← OKF v0.1 engine (parser, reader, writer, 6 MCP tools)
├── bridge/                    ← WordPress adapters for lib/core domain contracts
└── ... (42 subdirectories total)
```

### Pro addon (commercial — not shipped to .org)
```text
addons/pro/
├── mcp-ai-wpoos-pro.php       ← Pro entry point (modular registry)
├── includes/tools/            ← ~1,376 pro tool classes
├── includes/admin/            ← Pro dashboards, settings
├── includes/blocks/           ← ~30 React-based Pro SPAs
└── config/spa-manifests/      ← Per-toolkit JSON manifests
```

### Extracted AI engine (framework-agnostic — lib/core/)
```text
lib/core/                      ← ~1,060 first-party PHP files under src/, Hexagonal Architecture
├── src/Domain/Contract/       ← 123 domain contracts (ports)
├── src/Application/           ← ChatOrchestrator, ProviderRouter, ToolRegistry, SkillRegistry
├── src/Infrastructure/        ← 16 AI provider clients, SSE handler, cost calculator
├── src/Tool/                  ← 677 framework-agnostic tool classes
└── composer.json              ← Composer-installable as nvoos/core (PHP 8.2+)
```
**Important:** `lib/core/` is the extracted AI orchestration engine — it uses Hexagonal Architecture (Ports & Adapters) and is framework-agnostic. It has its own test suite and PHPStan linting. The WordPress bindings live in `includes/bridge/`. This is NOT the same as the standalone `core/` plugin below.

### Standalone Core plugin (separate product, lightweight — core/)
```text
core/
├── mcp-ai-wpoos-core.php      ← Standalone MCP server framework
├── includes/                  ← Baseline tools (posts, media, users, taxonomies)
└── README.md                  ← SEPARATE plugin — shares NO code with main plugin or lib/core/
```
**Important:** `core/` is an independent plugin with its own MCP server implementation. It is a lighter-weight alternative for users who only want basic MCP tool exposure — not the full AI assistant. Do not confuse it with `lib/core/`.

---

## 4. Addon Inventory (Production vs Experimental)

The monorepo contains **32 addon directories** under `addons/` (33 entries in the [ADDON_INVENTORY.md](ADDON_INVENTORY.md) inventory, including the standalone `core/` plugin). See the inventory for full details including license, version, and dependencies.

### Production (actively maintained — review priority)

| Addon | Version | License | Notes |
|---|---|---|---|
| **Pro** | (live) | Proprietary | 37 toolkits, ~1,376 tools, commercial license. E-commerce, CRM, document generation, media, healthcare, legal, scheduling, analytics. |
| **Graphify** | 0.6.0 | Proprietary | Knowledge graph builder. Entities, relationships, WooCommerce/Wikidata/RSS/SPARQL/CSV drivers. |
| **Chat SPA** | 0.7.0 | GPLv3 | React chat surface (Vercel AI SDK). Shortcode + Gutenberg block. |
| **Docs Hub** | 0.5.3 | GPLv3 | React SPA documentation browser (GitBook-style Markdown rendering). 0.5.2 added the NV oOS Complete checkout upsell (admin-only vendor REST, Stripe purchase modal, External Services disclosure); 0.5.3 fixed the checkout config-object name, made rebuilds reliable (live cache no longer cleared on settings saves/updates), and passed the wp.org pre-submission gate (PCP 0 blocking errors — **live on the directory**). |
| **Algorave** | 1.0.7 | AGPL-3.0 | Live-coding music. Tone.js/Strudel, MIDI export, audio visualization. F-AI-01 accepted with rationale (raw-eval gated behind `WP_MCP_AI_ALLOW_TONEJS_EVAL` + `edit_posts`; warning UI added). |
| **Fantasy Football** | 0.1.0 | Proprietary | ESPN/Yahoo Fantasy Sports API. Team management, player research, trade analysis, AI logo generation. |
| **Embedded** | 0.2.0 | Proprietary | Server-side llama.cpp GGUF inference + client-side WebLLM/WebGPU + P2P WebChat (WebRTC). Voice tool calling, OpenMed healthcare tools, MCP abilities. |
| **Canvas** | 0.1.0 | Proprietary | Platform-specific Tesseract PDF OCR binaries. |
| **Cornerstone3D** | 0.1.0 | Proprietary | Pre-built Cornerstone3D ESM bundles for DICOM medical imaging. |
| **SaaS Controller** | 0.3.0 | Proprietary | Cloudflare Workers + D1 + KV + AI Gateway deployment toolkit. One-click wizard, Plan/Apply, drift detector (0.3.0: Worker secrets + D1 schema folded into Plan/Apply). |
| **Cloudways Dashboard** | 0.1.0 | GPLv3 | SaaS operator dashboard (Velzon-themed React SPA). Cloudways server + WP site management. |
| **Comic Reader** | 0.5.0 | GPLv3 | CBR/CBZ/CB7/CBT comic reader & AI-powered creator (Komga-parity upgrade: Range serving, archive validation, per-user progress, continue-reading). React reading interface. |
| **NV oOS Astro Bridge** | 1.1.3 | GPLv3 (PHP proprietary · SPA `src/` MIT) | The WordPress half of the NV Astro storefront (Proposal 092): the Payload-compatible `nvoos-commerce/v1` envelope over WordPress + WooCommerce, the standalone Astro CMS `/manage` surface, the theme policy + shop globals, the five-route embedded checkout (Store API in-process dispatch, Stripe nonce CSP), the hosted-checkout fallback + Settings page, and the one-time native→Woo catalog migration (Proposal 112 — `migrate-native` CLI, dry-run by default). |
| **LibreChat** | 0.1.0 | GPLv3 | Sandboxed Python/JavaScript code interpreter, TTS/STT speech services, web search reranker. |
| **Fleet Operator** | 1.0.0 | GPLv3 | External-operator governance (Hermes or any MCP/A2A host). Scoped `op_` credentials with audience binding, expiry, rate limits, revocation; MCP `tools/list` scoping + `tools/call` enforcement; admin page, WP-CLI, Hermes YAML + Zed/VS Code/Claude Desktop config generators (`generate_zed_json()`/`generate_claude_json()` through the npx bridge), skills pack. |
| **Media Worker** | 3.4.0 | GPLv3 | Docker-based Node.js sidecar. 11 route handlers (image, video, pdf, ocr, email, social, code, data, document, browser, workflow) plus native `/api/crawl/*` endpoints (single-URL Markdown, batched crawling, link scans) and a Crawl4AI-compatible facade. Queue module with concurrent processing. Multi-tenant shared worker mode since v2.4.0 (`SITE_TOKENS` per-site isolation, per-site rate limits); Phase 2 per-site provider keys (`SITE_PROVIDER_KEYS`) + usage counters + grouped temp TTLs; Phase 3 scale features (opt-in Redis rate-limit store, provider-keys file hot-reload). Timing-safe token auth, SSRF guard, sandboxed Puppeteer, rate limiting, Helmet. Worker routing with local fallbacks. |

### Experimental (works but limited testing)

| Addon | Version | License | Notes |
|---|---|---|---|
| **Page Agent** | 0.1.0 | GPLv3 | Alibaba Page Agent (MIT) browser copilot. Natural-language page control — click, type, navigate. Client-side only. |
| **MCP Gateway** | 0.5.1 | GPLv3 | Public fleet MCP endpoint (Express service, streamable HTTP MCP 2026-07-28) with MCP `2025-11-25` negotiation, `MCP-Protocol-Version` validation, key labels/fingerprints, Cloudflare Access JWT identity, per-user OAuth site binding (`GATEWAY_OAUTH_USER_SITES` / `GATEWAY_OAUTH_USER_SITE_CLAIM`), the `GATEWAY_OAUTH_PUBLIC_SITES` advertised-reach allowlist, `tools/list` titles and an OAuth-first landing page (0.5.1). Public API-key auth with rotation, per-key rate limits, `<site-slug>.<tool>` namespacing, graceful per-site degradation, fail-closed env config. Subtree mirror to `nvoos-mcp-gateway`. |
| **mcp-wordpress Gateway** | 0.2.0 | Proprietary (pinned MIT upstream) | Auth-gated Streamable HTTP MCP server on pinned docdyhr/mcp-wordpress internals (Node 22, Cloudways Velocity) — Express `/healthz` + `/mcp` with timing-safe `X-MCP-Token` auth, tool allow/deny policy, and the Proposal 094 governance layer (traceparent, token-bucket quotas, deny-lists). Deploys via subtree split to the `nvoos-mcp-wordpress` mirror. |
| **ChatGPT Plugin** | 0.2.0 | GPLv3 | ChatGPT / Codex plugin package connecting OpenAI agent surfaces to the site's native MCP bridge. Portable `plugin.json`/`mcp.json` (+ `.codex-plugin` overlay), three skills, full `extensions.com.openai` submission metadata (0.2.0, #7379), Pages privacy/terms. Syncs via subtree split to `nvoos-chatgpt-plugin`. |
| **ChatGPT Gateway Plugin** | 0.1.0 | GPLv3 | The public-directory ChatGPT/Codex entry locked to `https://mcp.nvoos.pro/mcp` (Proposal 101) — dual manifests, `demo_*` namespaced skills, canonical-URL validate gate, publisher Pages. Syncs to `nvoos-chatgpt-gateway-plugin`. |
| **Claude Gateway Plugin** | 0.1.4 | GPLv3 | The Anthropic-directory Claude Code entry (`nvoos-gateway`) — one `http` MCP server with a sensitive `userConfig.api_key` → Bearer binding, no executable surfaces (the validator stays in the monorepo), directory-listing metadata + Pages privacy/terms, and the documented OAuth 2.1 alternative. Syncs to `nvoos-claude-gateway-plugin` (its marketplace). 0.1.4 scrubs the directory text-scan triggers (install wording, shell commands, variable names, settings filenames) from every shipped file. |
| **Schedule Anything** | 0.1.2 | Proprietary | Full SaaS booking platform with Stripe, calendar management, multi-tenant architecture, and single-site sole-tenant mode (Proposal 082) — activates on non-multisite installs with idempotent self-provisioning. **0.1.2 (v1.2.9):** the live `sa-tools` registry route, server-decided toolkit entitlements, multisite admin capability grants, preset facets + pagination, and idempotent toggles. |
| **Schedule Anything SPA** | 0.2.0 | Proprietary | React SPA frontend (Vite + Tailwind v4) for Schedule Anything. |
| **Design System** | 0.3.0 | GPLv3 | Design token system + token-driven email templates (formerly "Crocoblock DS" at `addons/crocoblock-ds/` — renamed 0.1.0 → 0.3.0). 55+ CSS tokens, admin editor, DTCG export, a11y tokens, 8 addon-provided email-template tools. |

### Blueprint-generated (minimal manual review)

| Addon | Version | License | Notes |
|---|---|---|---|
| Canvas Toolkit | 0.2.0 | GPLv3 | SPA blueprint-generated canvas surface. |
| Document Editor | 0.2.0 | GPLv3 | SPA blueprint-generated document editing surface. |
| Media Studio | 1.0.0 | GPLv3 | SPA blueprint-generated media management (zoom/pan/drawing) with the AI fashion-production suite (0.6.0). |
| Toolkit Shell | 0.3.0 | GPLv3 | Manifest-driven React SPA shell (CRM, calendar, financial, legal, ecommerce toolkits). |

### Non-WordPress components (reference only)

| Component | Directory | Type | Description |
|---|---|---|---|
| Cloud Worker | `addons/cloud-worker/` | Cloudflare Worker | SaaS backend. Inference proxy, Stripe billing, D1 ledger. Deployed independently. |
| Tenant Router | `addons/tenant-router/` | Cloudflare Worker | Edge-level routing for Schedule Anything multi-tenant SaaS (Cloudflare KV + REST fallback). |

---

## 5. Known Issues (What Needs Attention)

The April 2026 security audit ([SECURITY_AUDIT_2026_04.md](../operations/compliance/SECURITY_AUDIT_2026_04.md)) found **50 findings: 0 Critical, 5 High (3 Fixed + 2 Partially Fixed), 14 Medium (all Fixed), 21 Low (19 Fixed), 10 Informational.** Additional hardening in May–June 2026 (v1.1.15–v1.1.27) resolved 1 Critical + 5 Warnings from code review. **Phase 3 operational security hardening** (July–August 2026, v1.1.38–v1.1.50) added 3 new security classes (audit logger, CSP headers, request guard enhancements), CORS posture signals, error-verbosity control, auth brute-force detection, body-size enforcement, asset-fingerprinting prevention, and OAuth hardening.

### Closed since the v1.1.52 snapshot (F-AUTHZ-01, F-AI-01, F-CMP-04 — closed in v1.1.65, 2026-08-28):
| ID | Severity | Status | What |
|---|---|---|---|
| F-AUTHZ-01 | High | ✅ Fixed | Webhook routes with `__return_true` permission callbacks — 4 fixed via signature verification (Telegram, agent-card ×2, Google Chat); final sweep added inline justification comments to every remaining legitimately-public route (Twitter CRC GET ×2, WhatsApp verify GET ×2, Messenger verify GET, Telegram Mini App page/validate ×4). |
| F-AI-01 | High | ⏭️ Accepted | Algorave live-coding `new Function()` sandboxing — accepted with rationale: gated behind `WP_MCP_AI_ALLOW_TONEJS_EVAL` (default `false`) + `edit_posts`; Strudel engine is the safe default; added raw-eval warning banner + one-time per-session confirm-on-execute. Sandboxed iframe mandatory only if the addon ships on WP.org or Guest Access becomes public. |
| F-LINT-02 | Low | ✅ Resolved | Pro tree PHPCS blanket exclusion removed. 93% error reduction (1,143 → 82). Remaining errors are parse-error files (8 files) and naming conventions (addons use `NVOOS_*` naming). |
| F-CMP-04 | Low | ✅ Fixed | Minified JS without source maps — final sweep confirmed every plugin-authored bundle has a sibling map (page-agent esbuild emits external maps; tma-markdown regenerated). Third-party vendor bundles exempt per the R-Q-06 Chart.js precedent. |
| R-T-01 | — | ✅ Resolved | PHPCS re-enabled on `addons/pro/` via PRs #5070, #5078. |

### Recently fixed (Phase 3 hardening, July–August 2026):
- **11 HIGH/P0 security vulnerabilities** from July 2026 compliance review — all fixed (audit logger REST hook, destructive ops confirmation gate, credential token expiry, OAuth hardening, error verbosity control, exception guard, SSE connection limits, JSON depth enforcement, body size enforcement, asset version stripping, CORS posture)
- Security classes expanded from 7 → **10** (added audit logger, CSP headers, new posture signals)

See [SECURITY_POSTURE.md](../operations/security/SECURITY_POSTURE.md) for the full current state.

---

## 6. How to Set Up a Dev Environment (5 minutes)

```bash
# Option 1: Docker (recommended)
# Use --depth 1 for a fast shallow clone (repo is very large at ~5,000 PHP files)
git clone --depth 1 https://github.com/nvdigitalsolutions/mcp-ai-wpoos.git
cd mcp-ai-wpoos
docker compose up -d
# → http://localhost:8000  (admin: admin / password)

# Option 2: Codex script
bin/codex-startup.sh
# → http://localhost:8000  (admin: admin / password)

# Install dependencies and run quality checks
composer install
composer run lint          # WPCS on the whole tree
composer run lint:base     # WPCS on the WP.org-shippable subset
composer run lint:compat   # PHP compatibility check (7.4–8.3)
composer run test          # PHPUnit suite (base plugin)

# lib/core quality checks (framework-agnostic engine)
cd lib/core
composer install
composer run lint          # PHPStan analysis
composer run test          # lib/core unit tests

# Plugin-check (simulates .org review)
composer run build         # Creates the distributable ZIP
# Then run `wp plugin-check` against the ZIP
```

---

## 7. Scoping Advice (Limited Budget)

If you have limited budget for a review, focus on this order:

### Phase 1: High-priority (~4-6 hours)
1. **Base plugin security surface** — REST endpoints (151 route registrations across 36 files), tool permission callbacks, nonce coverage, input sanitization in `includes/tools/`, output escaping in `includes/rest/`
2. **Authentication** — Credential storage (encrypted API keys), token generation, guest token flow. Now with 13 security classes including the AI safety guard, audit logger, CSP headers, request guard, read-only profile gate, and the CORS guard.
3. **External service exposure** — 45 base + 3 Pro external services documented in `docs/reference/EXTERNAL_SERVICES.md`

### Phase 2: Architecture review (~3-4 hours)
4. **Plugin architecture** — DI container usage, class loading, lifecycle hooks (60+), singleton patterns
5. **Base/Pro separation** — Verify no pro feature gating in base plugin
6. **Tool registry** — How ~1,731 tools are registered and discovered
7. **lib/core extraction** — Hexagonal Architecture (32 domain contracts, 21 WordPress adapters), agentic loop, provider routing, 109+ migrated tools. `includes/bridge/` adapters.

### Phase 3: Deep dives (~4-6 hours, if budget allows)
8. **Pro addon security** — Shell-exec tools (gated), file operations, npm dependencies
9. **OKF engine** — `includes/okf/` knowledge format parsing/writing, 6 MCP tools
10. **SPA addons** — React bundle security, data flow from SPAs to REST
11. **Graphify** — SQL preparation, graph data ingestion
12. **Algorave** — Live-coding sandbox, `new Function()` usage

### What to skip on a tight budget:
- The standalone `core/` plugin (separate product, v1.0.0, not related to lib/core)
- Blueprint-generated SPAs (Canvas Toolkit, Document Editor, Media Studio, Toolkit Shell)
- The Cloud Worker (not a WP plugin, deployed independently)
- Non-WP components (AI Platform, Tenant Router)
- ISO 27001 / SOC 2 / HIPAA compliance docs (aspirational, not certification)

---

## 8. Key Files to Read First

| Order | File | Why |
|---|---|---|
| 1 | `mcp-ai-wpoos.php` | Main plugin entry point, see how it boots |
| 2 | `includes/class-wp-mcp-ai-plugin.php` | Kernel — initializes all subsystems |
| 3 | `includes/class-wp-mcp-ai-rest.php` | All REST route registrations |
| 4 | `includes/class-wp-mcp-ai-tool-registry.php` | How tools are registered and executed |
| 5 | `includes/tools/class-wp-mcp-ai-tool-base.php` | Base tool class — capability checks, execute contract |
| 6 | `includes/security/README.md` | Security infrastructure overview (10 classes) |
| 7 | `includes/okf/README.md` | OKF v0.1 knowledge format engine |
| 8 | `lib/core/README.md` | Extracted AI engine — Hexagonal Architecture, domain contracts, adapters |
| 9 | `includes/bridge/README.md` | WordPress adapters for lib/core contracts |
| 10 | `CLAUDE.md` | Coding standards, tool patterns, security rules |
| 11 | `AGENTS.md` | Multi-agent coordination rules |
| 12 | `docs/operations/compliance/TRACEABILITY.md` | All .org compliance fixes |
| 13 | `docs/operations/compliance/SECURITY_AUDIT_2026_04.md` | April 2026 audit findings |
| 14 | `docs/operations/security/SECURITY_POSTURE.md` | Current security posture (including Phase 3 hardening) |
| 15 | `docs/project/ADDON_INVENTORY.md` | What each addon does and its status |
| 16 | `docs/features/security/user-restrictions.md` | User-restriction registry + admin/REST/CLI surfaces (v1.1.60) |
| 17 | `docs/user-guides/conversation-import.md` | Conversation import → transcript CCT (v1.1.60) |

---

## 9. How This Plugin Was Developed

This is an AI-assisted project. The development uses a structured multi-agent pipeline documented in `AGENTS.md` and `CLAUDE.md`. Every change goes through human review and approval before merging.

The project currently employs:
- **Claude Code** — primary coding agent (feature implementation, bug fixes, refactoring)
- **GitHub Copilot** — inline suggestions and code completion
- **OpenAI Codex** — prototyping and exploration
- **BMAD Agents** — 6 internal workflow agents (`.bmad/agents/*.yaml`) running inside NV oOS assistants
- **Zed Agent Skills** — 82 coding-time skills (`.agents/skills/`: 20 wp-* WordPress plugin development patterns + 36 design-* skills + 26 mcp-ai-* operational guides incl. mcp-ai-wpoos-plugin)

See [AI-Assisted Development](../developer/AI_ASSISTED_DEVELOPMENT.md) for full transparency about the tools, workflow, and what this means for code review.

---

## 10. Compliance Status at a Glance

| Framework | Status | Notes |
|---|---|---|
| WordPress.org Plugin Guidelines (18 rules) | ✅ 100% | All 35+ violations resolved across v1.1.1 → v1.1.22. Most recent re-audit: May 23, 2026. |
| `wp plugin-check` | ✅ Passes | Gating job in CI |
| PHPCS (base tree) | ✅ 0 errors, 0 warnings | 796 files |
| PHPCS (Pro tree) | ✅ ~82 errors | Down from 1,143 (93% reduction in May 2026). Out of .org scope. Remaining: 8 parse-error files + intentional `NVOOS_*` naming. |
| PHPStan (lib/core) | ✅ Clean | Framework-agnostic engine, level 8 analysis |
| Security audit (April 2026) | ✅ 0 Critical, 2 Partially Fixed High (addons only) | 3 of 5 Highs already Fixed. May–June 2026 hardening + July–August 2026 Phase 3 hardening added. |
| Phase 3 hardening (July–August 2026) | ✅ 11 HIGH/P0 fixed | 10 security classes, CORS, auth brute-force, error verbosity, asset fingerprinting, OAuth hardening |
| `composer audit` | ✅ Clean | Root + Pro + lib/core trees |
| `npm audit` | ✅ Clean (root) / ⏭️ Accepted (pro) | One dev-only accepted risk |
| ISO 27001 / SOC 2 / HIPAA | 📋 Aspirational documentation | Not a certification |

---

**Questions?** Start with this document, then drill into the specific files listed in Section 8. If you need a working install, the Docker environment spins up in under 5 minutes.
