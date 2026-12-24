# Release-window ledger (docs & release catch-up)

Moved out of `SKILL.md` on 2026-11-08, where it had grown to 39 KB of a
98 KB file against Zed's ~100 KB skill-load limit. This is the per-pass
catch-up narrative, newest first: the plan file for each pass plus the scope
rules that pass executed. Consult it when a later pass needs the precedent
behind a classification decision - how an uncovered PR, a superseded build
set, or a bundled-notes drift was handled in an earlier window.

- **1.2.41 pass** — `docs/project/plans/1.2.41-docs-catch-up.md` (PRs **#9100–#9113**, window from the 1.2.40 release commit `f01612a446` (tag `nvdigital-oos-v1.2.40`) to `ae5c090843`; built on a clean `origin/alpha-working` worktree): **Content Graph 1.0.14 continuous lens exploration** (Proposal 231, #9108/#9111 — six additive opt-in explorer capabilities `visual_lens_enabled`/`visual_depth_focus`/`visual_color_by`/`visual_cluster_mode`/`visual_tour_enabled`/`views`, shortcode atts `lens`/`depth_focus`, two Proposal 065 npm packages `nvoos-graph-theme` + `nvoos-content-graph-client` 1.1.0; the release was briefly named 1.1.0 then corrected back to 1.0.14 per the wp.org live-version rule), **ShedCloud client-app tier** (Proposal 200, #9104 — new `addons/shed-client` 0.1.0-alpha.1 + `examples/nvoos-shed-pilot`) + **MCP Gateway tool-prefix validation** (Proposal 225 — reject an unbound-site tool prefix; 3 tests, unversioned under 0.6.0), **`research_product` gpt-6 `max_completion_tokens` 400 fix** (#9102 — research-completion trait matches `/^gpt-[5-9](?:\.|$)/` + o-series; OpenAI client one-shot 400 self-heal), **npm advisories** (#9107/#9112/#9113 — `parse5` 8.1.1, `es-toolkit` 1.53.1, `sanitize-html` 2.18.2, `hono` 4.13.26, `domutils` 4.1.2, `postcss-selector-parser` 7.2.1, `axios` 1.23.0, `http-cache-semantics` 4.3.0; `saas-controller` npm 10 `ci` fixed), **Media Studio Live Preview blueprint + NV Digital palette** (#9109/#9110) and **WooCommerce `set_id()` trap docs** (#9103), **skills** (#9100/#9105/#9106 — `design-stitch-design-framework`, `hermes-mcp-orchestration` + `hermes-bmad-context`, skill-placement guard). **In-window `@since`:** one `@since 1.2.41` in `includes/class-wp-mcp-ai-openai-client.php` matches the shipping version (no correction owed); content-graph `@since 1.0.14` ×4 is the sub-project line. **Build set:** the 1.2.39 oOS set (**30 files** — 9 root incl. 4 `.sha256`, 2 optional-components, 19 toolkit-addons) removed; 1.2.40 stays as the fallback and `build/nvoos-content-graph-v1.0.14.zip` is the current content-graph artifact (the superseded `v1.1.0` ZIP was replaced in-window). Counts: **~413 base + ~1,471 Pro (~1,884 — unchanged)**, chat providers 19, addons **36** (new `shed-client` 0.1.0-alpha.1; content-graph 1.0.14), packages **30**, catalog v2026.12.20 unchanged (266 models, 18 catalog providers), security classes 13, base REST controllers 37, skills **103** (three new; MAINTAINER_MAP 100→103 / 28→30 reconciled). **New plan:** `docs/project/plans/1.2.41-docs-catch-up.md`.
- **1.2.40 pass** — `docs/project/plans/1.2.40-docs-catch-up.md` (PRs **#9079–#9097**, window from the 1.2.39 release commit `b91455ef49` (tag `nvdigital-oos-v1.2.39`) to `c40979a7e8`; built on a clean `origin/alpha-working` worktree): **Robotics Mathematics Pro Toolkit** (Proposal 220, #9090/#9091 — 18 deterministic `robo_math_*` Pro tools gated by `enable_robotics_math_toolkit`, pure-PHP, REP 103, 20-fixture oracle catalog, 5 schedule presets, tools-section memory count 41, capability-flag catalogue), **Python media-worker sidecar** (Proposal 221, #9092 — `addons/media-worker-py` 0.1.0, 2D geometry/CRS/barcode/audio routes, Node worker proxy), **Fleet Operator** operator MCP loop unblocked + Hermes on Cloudways (#9087), **NV oOS WebUI bundle** (Proposal 219, #9088/#9089) and **Proposal 222** MCP-first orchestration plan (#9095), **Docs Hub 0.17.1 → 0.17.2** (directory links resolve to their landing page, #9080), **dictation app** Unsloth Stage-2 provider + app 0.6.0 (#9082–#9084), host-identifier scrub gate (#9096), Pro WPCS budget drift (#9093), PHPUnit concurrency cancel (#9079). **In-window `@since` correction:** one `@since 1.2.37` in `includes/class-wp-mcp-ai-rest.php` (`wp_mcp_ai_default_assistant_for_request` filter — added in #9087) corrected to **1.2.40** in a leading `fix:` commit. **Build set:** the 1.2.38 oOS set (**30 files**) + the superseded `build/nvoos-docs-hub-v0.17.1.zip` (+ `.sha256`) removed; 1.2.39 stays as the fallback and `v0.17.2` is the docs-hub artifact. Counts: **~413 base + ~1,471 Pro (~1,884 — +18 Pro)**, chat providers 19, addons **35** (new `media-worker-py` 0.1.0, Docs Hub 0.17.2), packages 28, catalog v2026.12.20 unchanged (266 models, 18 catalog providers), security classes 13, base REST controllers 37, skills **100** (dictation-app bundled mirror re-synced; overview description payload unchanged, no trimming owed). **New plan:** `docs/project/plans/1.2.40-docs-catch-up.md`.
- **1.2.39 pass** — `docs/project/plans/1.2.39-docs-catch-up.md` (PRs **#9042–#9077**, window from the 1.2.38 release commit `4462a082f4` (tag `nvdigital-oos-v1.2.38`) to `6c27fac662`; built on a clean `origin/alpha-working` worktree): **December 20, 2026 model catalog refresh** (`2026.12.20`, #9054 — 266 models, 18 catalog providers; new `gpt-6.3-astra`, `gemini-helium`, `gemini-live-1`/`-duplex-1`, `gemini-transcribe-1`/`-live-1`, `gemini-decision-1`/`-2`, `gemini-nano-banana-3`; `gpt-5` family + `gemini-4-argon` retired with migration entries; new optional `modality` field on the 19 non-chat entries; `get_models_by_provider()` chat-only default; Laravel mirror regenerated), **MCP Gateway 0.5.1 → 0.6.0** (Proposal 215, #9056 — `GATEWAY_ROUTE_LADDER` failover, breaker, `GET /admin/route`, `GATEWAY_ADMIN_TOKEN_PREVIOUS`, `operator_token_stale`; `.claude-plugin/plugin.json` + `server.json` version pins corrected 0.5.1 → 0.6.0 in-pass — the partial-bump rule), **Docs Hub 0.13.0 → 0.17.1** (#9042/#9043/#9047/#9049/#9051/#9077 — sidebar folder tree, design-system branding, lint accuracy, broken-link filter, react-markdown v10 callout + inline-code fix), **Astro Forge** Proposal 216 site MCP operator controls + publication-gate triage + shared-mirror deploy (#9062–#9075), learning-repo patterns (#9073), **dictation app** Stage-2 provider chain (#9060/#9061), `bin/check-content-html.php` (#9076), wp.org artifacts refresh (#9074). **In-window `@since` correction:** one `@since 1.2.38` in `includes/class-wp-mcp-ai-model-config.php` (added post-ship in #9054) corrected to **1.2.39** in a leading `fix:` commit. **Build set:** the 1.2.37 oOS set (**30 files**) + the superseded `build/nvoos-docs-hub-v0.13.0.zip` … `v0.17.0.zip` (with `.sha256` pairs) removed; 1.2.38 stays as the fallback and `v0.17.1` is the docs-hub artifact. Counts: **~413 base + ~1,453 Pro (~1,866 — unchanged)**, chat providers 19, addons **34** (Docs Hub 0.17.1, MCP Gateway 0.6.0), packages 28, catalog v2026.12.20 (266 models, 18 catalog providers), security classes 13, base REST controllers 37, skills **100** (dictation-app bundled mirror re-synced; overview description payload 45,953 B). **New plan:** `docs/project/plans/1.2.39-docs-catch-up.md`.
- **1.2.38 pass** — `docs/project/plans/1.2.38-docs-catch-up.md` (PRs **#9029–#9039**, 11 PRs + 9 build commits, window from the 1.2.37 release commit `ebb5259d39` (tag `nvdigital-oos-v1.2.37`) to `1311a14144`): **Unsloth Local AI Provider** (Proposal 213, #9037 — the 19th chat provider: `WP_MCP_AI_Unsloth_Client` + `WP_MCP_AI_Unsloth_Provider_Client`, required API key `sk-unsloth-…` stored encrypted and never echoed, `enable_tools: false` always, SSE streaming, thinking mode `auto`/`on`/`off`, vision, `GET /v1/models`, settings `enable_unsloth`/`unsloth_endpoint_url`/`unsloth_model`/`unsloth_api_key`/`unsloth_thinking_mode`, embedded backend order Unsloth → server-side llama.cpp → WebLLM, Pro inference-backend selector, `lib/core` `UnslothClient` + `OpenAiCompatibleClient::applyProviderPayloadOptions()`, Laravel/Craft/WordPress `SettingsStore` maps + `providers__unsloth` catalogue), **`graphic_editor_plus` `add_logo` placement engine** (#9029/#9031/#9032/#9033/#9035 — 25-box candidate grid + vision priors, `logo_anchor`, busyness size ladder, `logo_role`, `logo_allowed_anchors`, solid-patch rescue + `logo_avoid_boxes`; base, parameters only), **Docs Hub 0.5.3 → 0.13.0** (Proposal 212, #9039 — knowledge-base parity: app shell, route mode + SSR, sitemap/SEO/JSON-LD, `llms.txt`, Markdown export, Docs MCP, analytics/feedback + Insights, opt-in Ask AI, wp-admin editor `nvoos_docs_edit`, opt-in GitHub PR authoring; `Requires PHP: 7.4`; `build/nvoos-docs-hub-v0.13.0.zip`; 157 files), **Media Studio 1.0.1 → 1.0.2** (#9036 — `wp_unique_filename()` destinations, `get_temp_dir()` in `gd_resize()`, export `references[]` authorization + user-scoped provenance; rebuilt 32-file ZIP), Vite/semver advisories (#9038), Velocity sync preflight + Flowhub PHPUnit isolation (#9030/#9034). New scope rules executed: **a chat provider added ahead of the catalog moves the chat-provider count** (19 chat providers vs 18 catalog providers; plugin-header Description 18 → 19 + KB/test surfaces); **in-window `@since` correction** — three `@since 1.0.0` tags in the two new Unsloth base files corrected to the shipping 1.2.38 in a leading `fix:` commit, module-family tags recorded not fixed (`0.11.0` ×138, `0.12.0` ×137, `0.7.0` ×105, `0.8.0` ×96, `0.10.0` ×92, `0.6.0` ×80, `0.9.0` ×58, `0.13.0` ×45 docs-hub modules, `0.2.0` ×9 embedded, `3.9.0` ×6 `lib/core`, `1.0.0` ×6 package/module lines); **description-budget re-trim** — the machine's global skills grew +114 B since 1.2.37 (46,036 B / 46,000 B, 36 B over) → trimmed `wp-action-scheduler` (−48 B) and `wp-plugin-presenter` (−35 B) and re-synced their bundled mirrors → 45,953 B (47 B headroom); **profession snapshot sync** — the KB `technology.json` refresh made the Laravel snapshot stale (`tool-readiness.yml` G5) → `php bin/sync-professions.php` regenerated `technology.json` + `manifest.json` (12 files, 260 professions, `sha256:7665cb0e47120358`) in a follow-up `fix:` commit; **skill-size split** — `mcp-ai-wpoos-plugin/SKILL.md` crossed 100 KB (100,052 B) after the new section → the v1.1.93–v1.2.34 quick-notes block (16,497 B) moved to `reference/release-notes-archive.md` (and the bundled mirror) → ~84 KB. **Build set:** the 1.2.36 oOS set (**30 files**) plus the superseded `nvoos-docs-hub-v0.5.3.zip` removed; 1.2.37 stays as the fallback. Counts: **~413 base + ~1,453 Pro (~1,866 — unchanged)**, chat providers **19** (Unsloth), addons **34** (Docs Hub 0.13.0, Media Studio 1.0.2), packages 28, catalog v2026.12.07 (262 models, 18 catalog providers), security classes 13, base REST controllers 37, skills **100**. **New plan:** `docs/project/plans/1.2.38-docs-catch-up.md`.
- **1.2.37 pass** — `docs/project/plans/1.2.37-docs-catch-up.md` (PRs **#8995–#9027**, 24 PRs + 14 build commits, window from the 1.2.36 release commit `f16b8c5881` (tag `nvdigital-oos-v1.2.36`) to `75b1b13bd8`): **Robotics Training Pro Toolkit** (Proposal 210 — 24 `robotics_*` tools, Team Academy + off-robot read-only Robot Companion, `enable_robotics_training_toolkit`/`enable_robot_companion`), **Flowhub Order Ahead** (Proposal 211 — 5 `flowhub_*` tools, OAuth2/Auth0 client, signed postback controller `mcp-ai-pro/v1/flowhub/order-postback`, WP-CLI, logger redaction, new `flowhub-order-ahead` skill), **durable ACP sessions + transcript projection** (Proposal 209 — `{prefix}mcp_ai_acp_sessions` schema v2, stable `iss`/`sub` principals, 30-day TTL, hourly reconcile + `wp mcp-ai acp reconcile`, privacy export/erase; Laravel `nvoos_acp_sessions` + `DatabaseAcpSessionStore`/`TranscriptAcpSessionProjector` + reconcile/prune commands; `lib/core` projector contracts), **MCP Gateway 0.4.0 → 0.5.1** (per-user OAuth site binding, `GATEWAY_OAUTH_PUBLIC_SITES`, `tools/list` titles, OAuth-first landing page), **Claude Gateway Plugin 0.1.3 → 0.1.4** (directory text-scan scrub + validator rule), **nvoos-acp 0.1.0 → 0.1.3** (OIDC trusted publishing, bare commands + Windows shims, non-stdio skipped), **source-available licensing** + Complete Console third-party notices, Media Studio clean wp.org ZIP + PCP matrix (no version bump), Content Graph 1.0.12 → 1.0.13 (flag-not-edit), `graphic_editor_plus` vision-aware logo placement (base, parameters only), Velocity persistent-storage docs. New scope rules executed: **in-window `@since` correction** — one logger line (`@since 1.2.36` → 1.2.37, #9024), module-family tags recorded not fixed (`1.0.0` ×95 robotics, `2.5.0` ×46 Flowhub, `3.6.0` ×8 `lib/core`, `1.8.1` ×4 `lib/laravel-adapter`, `1.0.13` ×3 content-graph); **skill count fold-in** — 99 → 100 in `AGENTS.md`/`copilot-instructions`/README repo map/`MAINTAINER_MAP.md`; **description payload re-measured after the new skill** — combined with the maintainer's 18 global skills the validator read 46,059 B (59 B over) → trimmed `wp-html-api`, `wp-plugin-dto`, `wp-query-cache` by 137 B (mirrors re-synced) → 45,922 B (78 B headroom); repo-only 39,816 B. **Build set:** the 1.2.35 oOS set (**30 files**) plus the superseded `nvoos-content-graph-v1.0.12.zip` (+ `.sha256`) removed; 1.2.36 stays as the fallback. Counts: **~413 base + ~1,453 Pro (~1,866; +29 Pro)**, addons **34** (MCP Gateway 0.5.1, Claude Gateway Plugin 0.1.4, Media Studio 1.0.1 ZIP rebuilt; content-graph 1.0.13), packages **28** (`nvoos-acp` 0.1.3), catalog v2026.12.07 (262/18), security classes 13, base REST controllers 37, skills **100** (new `flowhub-order-ahead`). **New plan:** `docs/project/plans/1.2.37-docs-catch-up.md`.
- **1.2.36 pass** — `docs/project/plans/1.2.36-docs-catch-up.md` (PRs **#8962–#8993**, 31 PRs + 5 build commits, window from the 1.2.35 release tag `6970514b58` to `d5a954b3b3`): **ACP v1 registry agent and dual-host bridge** (`@nvdigitalsolutions/nvoos-acp` 0.1.0 stdio adapter; ACP core in `lib/core`; WordPress `/wp-json/mcp-ai/v1/acp` + Laravel `/api/v1/acp*` behind `enable_acp_server`), **bootstrap autoload optimization + lazy Pro vendor** (#8991), **MCP Gateway 0.3.5 → 0.4.0** (2025-11-25 negotiation, header validation, key labels/fingerprints, Cloudflare Access identity, deploy-verify workflow), **Forge Bridge 0.8.0**, **Fleet Operator 1.1.0**, **Claude Gateway Plugin 0.1.3**, Astro Forge/deploy hardening (record-origin proxy default, walk prerender, port probe, SVG media placeholder, Pagefind facets, spacing tokens, gate-install/link) and the cron-migration/transcript-retention fixes. New scope rules executed: **in-window `@since` correction across package files** — 8 × `@since 1.2.31` in new `lib/laravel-adapter` ACP files (a past plugin version, lower than the package's existing 1.9.0 line) corrected to the shipping **1.2.36** in a leading `fix:` commit; **sweep every Zed→bundled mirror** — 12 stale pairs (4 in-window + 8 pre-dating the window) re-synced byte-identical, plus the plugin skill's `reference/` files; **repo-map counts/versions drift silently** — README plugins row (forge-bridge 0.6.1 → 0.8.0), Addon Inventory rows (Fleet 1.0.0 → 1.1.0, Gateway 0.3.4 → 0.4.0) and `MAINTAINER_MAP` (95 → 99 skills, 17 → 28 packages) reconciled; **skill reconciliation without in-window edits** — gateway-ops registry/manifest lines, laravel-runtime §27 and astro-forge gate-install/link added; **CG AI Platform mirror kept stamp-only** (OI-19). **Build set:** the 1.2.34 oOS set (**30 files**) plus the superseded `nvoos-fleet-operator-v1.0.0.zip` removed; 1.2.35 stays as the fallback. Counts: **~413 base + ~1,424 Pro (~1,837)**, addons **34** (Fleet 1.1.0, Gateway 0.4.0, Claude 0.1.3; forge-bridge 0.8.0), packages **28** (`nvoos-acp` 0.1.0), catalog v2026.12.07 (262/18), security classes 13, base REST controllers 37, skills **99** (payload 45,884/46,000). **New plan:** `docs/project/plans/1.2.36-docs-catch-up.md`.
- **1.2.34 pass** — `docs/project/plans/1.2.34-docs-catch-up.md` (PRs **#8896–#8933**, 38 PRs, window from the 1.2.33 catch-up merge `0ecabd5e78` to `3d744a9c28`): **v2 onboarding becomes the default first run** (Proposal 197) and **CRM communications intelligence** (Proposal 194 P1/P2) with DND v2, typed associations, tag/sending-identity/reputation/workflow/lost-reason/bot-persona/NPS primitives, a workspace snapshot export/import console and **+4 Pro** tools; **runtime trust & evaluation hardening** (Proposal 198, #8933 — confidence/calibration, dataset/eval evidence, drift/degradation, quarantine/trust, router weights, semantic rulers; no tool count change; Epic 8 parked); Astro Forge legacy shortcode normalization, Photon/media caps, scale anchors, deploy CI gating and Forge Bridge 0.6.1. New scope rules executed: **a merged PR can fall before the local-date filter but after the catch-up merge in UTC** — #8896–#8899 merged 2026-12-10 UTC and were recovered from the commit log, not the `merged:>=2026-12-11` search; **an open PR can merge mid-pass** — #8933 was open at orientation and merged at 2026-12-11T19:30:37Z, so the pre-PR re-check folded it into the window and rebased the branch; the inverse of the merged-without-trunk rule; **the previous release tag can be unpublished** — 1.2.33 has a build (`ba13434b81`) but no `nvdigital-oos-v1.2.33` tag, so the fallback rule and the tag-hygiene note are recorded; **a skill can silently cross the Zed load limit without a directory change** — the Astro Forge SKILL hit 100,336 B and was split to 95,586 B; **an in-window skill's body stamp can lag its metadata** — the plugin skill read 1.2.33 in frontmatter but 1.2.32 in the body, fixed to 1.2.34. **Build set:** the 1.2.32 oOS set (30 files) plus the superseded design-system 1.0.0, forge-bridge 0.3.2/0.3.3/0.3.4 and media-studio 1.0.0-dev ZIPs removed; 1.2.33 stays as the fallback. Counts: **~413 base + ~1,424 Pro (~1,837)**, addons 34 (Media Studio 1.0.0; Forge Bridge 0.6.1), catalog v2026.12.07 (262/18), security classes 12, base REST controllers 37, skills 98 (Astro Forge split; payload re-validated). **Open:** #8933 (Proposal 198) awaits merge; the 1.2.33 tag is still pending; OI-20 records the Proposal 194 residual surfaces and the Media Studio mirror token.
- **1.2.33 pass** — `docs/project/plans/1.2.33-docs-catch-up.md` (PRs **#8871–#8894** plus the un-numbered CRM branch merges, window from the 1.2.32 tag `14704630a2`; 626 files, +66,519/−5,787): the **CRM workspace** on both runtimes (Proposal 195 loops 1–10, Proposal 196) with **+5 Pro** tools, the Laravel **email-marketing 7/7 / project-management 19/19 / places 11/13** ports, Media Studio 1.0.0 standalone wp.org packaging, and Gateway 0.3.4. New scope rules executed: **the release tag, not the previous catch-up merge, bounds a shipped-window backfill** — #8852–#8870 merged after the 1.2.32 catch-up and before the tag, so they shipped in 1.2.32 and were backfilled there, while the CRM blocks the same PRs staged into `[1.2.32]` landed after the tag and were relocated to `[1.2.33]`; **a prior pass's "unchanged" claims are falsified by the tag boundary** — the 1.2.32 pass left QUICK_REFERENCE at 1.2.31, DOCUMENTATION_INDEX at the 1.2.29 post-window stamp, ADDON_INVENTORY at 1.2.31 with stale Astro Bridge (1.3.0 vs 1.3.2) and Media Studio (0.6.1 vs 1.0.0) rows, and the README architecture count at ~1,819; all swept; **a KB fact can stay at an older count** — `technology.json` still read ~1,769 from 1.2.29 beside the refreshed text files; **package/module `@since` families are conventions, not OI-1 groups** — `lib/laravel-adapter` `1.8.0` ×11, `lib/core` `3.2.0`/`3.3.0`/`3.5.0` and the Pro CRM module's `3.5.0`; **a bundled mirror can lag an in-window skill edit** — the plugin skill's Zed copy carried the 1.2.33+ OKF section while the bundled copy did not, so the pair was re-synced byte-identical. **Build set:** the 1.2.31 oOS set (**30 files**) plus the superseded `nvoos-astro-bridge-v1.3.0.zip`, `nvoos-media-studio-v0.6.1.zip` and `nvoos-media-studio-v0.8.0.zip` removed; 1.2.32 stays as the fallback. Counts: **~413 base + ~1,420 Pro (~1,833)**, addons 34 (Gateway 0.3.4), catalog v2026.12.07 (262/18), security classes 12, base REST controllers 37, skills 98 (payload 45,042/46,000). **Open:** the published 1.2.32 release body needs a notes refresh from the backfilled section.
- **1.2.32 pass** — `docs/project/plans/1.2.32-docs-catch-up.md` (PRs **#8813–#8850**, 38 PRs, window from the 1.2.31 catch-up merge `771049878d`): the **Canvas Studio / Nano Banana 3** wave (media-studio 0.8.0, five base image tools, two OKF tools, two POD Pro tools, the SPDX boundary gate); a pre-staged `[Unreleased]` block was converted, not duplicated. Scope notes: the pass was deliberately lightweight (P0 + two P1 skills + version bump + stale-ZIP removal) and left QUICK_REFERENCE/DOCUMENTATION_INDEX/FOR_REVIEWERS/ADDON_INVENTORY/tool-reference for a later pass — the 1.2.33 pass swept them. **The tag then moved past the catch-up merge to #8870**, which is the boundary the 1.2.33 pass used.
- **1.2.30 pass** — `docs/project/plans/1.2.30-docs-catch-up.md` (PRs **#8677–#8789**, 112 trunk PRs + 35 build commits, window from the 1.2.29 post-window catch-up merge `d01805388c`; 979 files, +127,181/−6,505): the **Frappe product suite (Proposal 189)** — one MIT `lib/core` client over Frappe 16's MCP server with a REST fallback, **46 new base tools** (discovery, reads/counts, draft-only creates, comments, aggregates/reports, ERP/Lending, Wiki/Gameplan/Raven/Suite/Insights/LMS/Builder/Education), bench-verified and redacted; the **OpenAI-compatible facade (Proposal 190)** — `lib/core/src/Application/OpenAi/`, both hosts, live streaming, reject-guest auth, a v1.0.1 contract + 21 vectors + smoke, plus the Frappe Flow LiteLLM provider; the **Frappe bridge (Proposal 187)** — `examples/nvoos-frappe-bridge` + a deterministic bench (13-check acceptance, Playwright harness/bench, V5/V6) and a hardened read-only ERPNext facade; Printful/POD, server-rendered variant PDPs, the **F&B reservations MVP** (+2 Pro), managed-site `/mcp`/availability/invoices/booking form, **Complete Console** route/a11y/budget gates (Proposal 188), dompurify 3.5.1, and a rebuilt/gated `CREDITS.md`; the **December catalog** (2026.12.07, 262/18). New scope rules executed: **a pre-staged `[Unreleased]` section is converted** (#8788's model-catalog block became `[1.2.30]`); **in-window `@since` correction is narrow** — 15 tags reading `1.2.29` on the new OpenAI controller (a file that first ships in 1.2.30) corrected to 1.2.30, while the Frappe `1.2.0`, reservation `1.0.0`, Pro JetFormBuilder `2.4.0`/`2.3.0` and `lib/core` 3.x tags are recorded module/package families; **a skill count can move without the README** — AGENTS.md/copilot-instructions read 98 while the README repo map still read 96, so the fold-in (count + both names) is owed; **an in-window Zed-only description trim leaves both bundled mirrors stale** — `wp-query-cache` was re-synced base + CG byte-identical; **the plugin-skill pair is re-synced and the CG trimmed copy is stamp-only**; **base REST controllers moved 36 → 37** (the facade controller); **the stale-ZIP rule removed the 1.2.28 set (30 files — 9 + 2 + 19)** while 1.2.29 stays as the fallback. Hygiene finding: the published `nvdigital-oos-v1.2.29` tag points at `393d1c3d8b` (#8675), one commit before the catch-up merge `d01805388c`, despite the release's `targetCommitish` recording the latter (docs-only delta); recorded for the release workflow.
- **1.2.29 post-window pass** — `docs/project/plans/1.2.29-post-docs-catch-up.md` (PRs **#8644–#8675**, 32 trunk PRs + 8 build commits, window from the 1.2.29 catch-up merge `02e2e02844`; 40 commits, 243 files, +32,651/−307): the **pilot-readiness enforcement stack** on the still-unshipped 1.2.29 line — REST policy gate (P1-5), DB resource plane + write-compiler tenant-column refusal (P1-7), the twelve-case negative matrix (P1-8), the WordPress audit chain/retention/export (A4-3/A4-4), the host-free `ClaimNormalizer` (P1-2), LangSmith/JSONL import (E2-3), the review queue + rubric v1 (E2-5), the provider matrix + Wilson intervals (E2-7/E2-9) and local manifests + smoke repeats (E2-8); gateway claims/scopes + the absent-`aud` hard 401 (P1-6/PD-2); the Python `TokenProvider` (PKCE/RFC 8707) + W3C trace propagation (A4-5/A4-6); the **Cognition Builder Profile** (Proposals 179/180); the MongoDB PD-11 evidence pack; and docs-contract/CI fixes. New scope rules executed: **a post-window pass corrects its own `@since` tags** — 36 tags reading `1.2.30`/`1.2.31`/`1.2.32` were corrected to the shipping **1.2.29** (the version will never exist for that code), while the `lib/core` 3.0.0/3.1.0 package tags stayed; **the previous pass's “unchanged” claims are falsified by the post-window** — the “no `@since` correction owed” line, the Pilot-readiness “Still open” list and the reviewer tool count (~1,762) were all swept; **a registry diff is not a tool count** — the `execute_tool()` DB-guard hook changed the registry file with zero registrations; **a skill can need reconciliation without being edited in-window** — the gateway-ops, dictation-app and polyglot-boundary skills were diffed against the shipped code and updated; **a stale-ZIP check can legitimately find none** — every `nvoos-*.zip` matched its header and the two-set retention (1.2.29 + 1.2.28) stood. Counts all held (~360/~1,409/~1,769; addons 34; catalog v2026.11.03, 251/18; security classes 12; base REST controllers 36). **Build set:** no removal; 1.2.29 stays current and 1.2.28 the fallback. OI-14/OI-15 re-verified; OI-18 extended. **Also folded in:** #8674 (git-ops session learnings, `.context/conventions.md` prepared-SQL rule, gateway README claims/scopes) and #8675 (test-suite prepared-SQL recipe) merged mid-pass; **a scope can be over budget from the window's own tests** — the test files added 14 errors/34 warnings to `tests` (372/357, 1649/1630, past the noise allowance); phpcbf plus a follow-up (fake runners moved to `tests/support/`, unused/reserved params fixed, test-only file I/O annotated) lands it at ~358/~1615, inside budget+noise; **a docs-scope file can break the trunk gate** — #8672's `mongo/init/01-seed.js` lacked SPDX + `@fileoverview`, failing Docs Contract and Licence Boundary on `alpha-working` (2 > 1 overview, 1 > 0 SPDX), repaired in a `fix:` commit.
- **1.2.29 pass** — `docs/project/plans/1.2.29-docs-catch-up.md` (PRs **#8604–#8642**, 36 trunk PRs + 8 build commits, window from the 1.2.28 catch-up merge `70a1516e90`; 44 commits, 545 files, +51,572/−2,290): the **Places directory toolkit** end to end (MIT `lib/core` domain + Pro WordPress adapter with `mcp_ai_place`, REST meta + `orderby`, grouped partner links; Proprietary Laravel adapter with `nvoos_places`/`PlaceStore`; the new Pro tool **`place_providers`**; fail-closed Tripadvisor/Booking/Uber Eats terms; the jamaicas.best 123-place/166-page forge), **pilot readiness Phase 0 (Proposal 177)** (policy/eval/audit cores, three `dbDelta` eval tables + the v2 run-pin table and the dataset repository, Week-0 pack, 10 ADRs), the **Kitesurf render backend (Proposal 178)** (opt-in CDP backend, canonical `/api/browser`, fail-closed egress, Docker G0 GO), forge-operations hardening (per-site isolation, design-less `verify --minimal`, actionlint), **Design System 1.0.2** + Plugin Check CI, and the dependency sweep (all 58 Dependabot alerts, npm 10 `ci` lock fix). New scope rules executed: **a shipped KB fact can carry a second stale count** (`technology.json` still had a `~1,747` phrase beside the refreshed `~1,768` line — both refreshed with the stamp); **`wp-*` descriptions can be trimmed without the bundled mirror moving** (six trimmed by #8604 left five bundled copies stale — re-synced); **two skills crossed Zed's load limit in-window** (astro-forge **100,173 B**, test-suite **100,084 B** — both split into `reference/`, now 94,770 B and 21,556 B); **an in-window addon bump leaves its inventory row stale** (Design System 1.0.2 vs row 1.0.1 — corrected in-pass); and **the Places toolkit's `@since 1.5.0` is a module convention**, not an OI-1 group (the two `@since 1.2.29` tags match the shipping version; `lib/core` 3.0.0/3.1.0 and `lib/laravel-adapter` 1.7.0 are recorded package families). **Tool count +1 Pro** (~360/~1,409/~1,769) with a zero-diff base registry and a 1,485 → 1,486 capability-flag catalogue; **addon count 34** with Design System 1.0.2. **Model catalog zero diff** (v2026.11.03, 251/18); security classes 12; base REST controllers 36; Media Worker 3.7.0 across all three surfaces. **Build set:** the 1.2.27 oOS set (**30 files**) + the superseded `nvoos-design-system-v1.0.1.zip` removed; 1.2.28 stays as the fallback. OI-14/OI-15 updated; OI-18 opened.
- **1.2.28 pass** — `docs/project/plans/1.2.28-docs-catch-up.md` (PRs **#8558–#8600**, 32 PRs with their own trunk commit + 10 build commits, window from the 1.2.27 catch-up merge `f730ceb82b`; 42 commits, +37,123/−1,796): **Proposal 176 classical ML engine** (eight estimators in `lib/core`, five Pro tools `ml_train`/`ml_predict`/`ml_evaluate`/`ml_list_models`/`ml_job_status`, read-only providers, `ml.training` RabbitMQ queue + `bin/ml-worker.php`, Platt/isotonic calibration, native/permutation explainability, evaluation v2, gated promotion + gate-safe rollback, drift/SLO/outcome trainer, ≤8 MB payload spill, WordPress + Laravel stores, operator guide/runbook), **Cognition 0.5.0 Capture Studio** (session-folder contract, on-change frames, workstation encoding) + the five-video series + one `feature-union.txt` consumed by CI and the publish workflow (which previously passed no `--features`), **Forge Bridge Playground live preview** (self-install-first ordering), **NV oOS Cloud hardening** (webhook on `/v1/*`, opt-in automatic tax, **SaaS Controller 0.3.0 → 0.4.0** with real D1/KV bindings and fail-closed), the **PHP 8 REST `floatval` fatal fix**, dependency sweeps (16/19 Dependabot alerts, `composer audit` clean, `cookie` 0.18.3, `tar` <8), and npm **0.1.0-alpha.5** for five packages. New scope rules executed: **an `[Unreleased]` section pre-staged by an introducing PR is converted, not duplicated** (#8600's ML release note became `[1.2.28]`); **in-window `@since` correction was not owed** (no `1.2.28+` tags; the SaaS Controller's `0.3.1`/`0.4.0` are the addon's own line); **the description budget can be over the gate without a skill being added** (46,620 → 45,906 B after trimming nine NV-authored descriptions); **a stale KB fact can pre-date the window** (`technology.json` still read ~1,745 — refreshed with the count line); **the plugin skill's own stamp can lag a release** (1.2.26 → 1.2.28) and **bundled mirrors were stale again** (three re-synced byte-identical). **Tool count +5 Pro** (~360/~1,408/~1,768) with a zero-diff base registry; **addon count 34** with the SaaS Controller 0.4.0 move. **Model catalog zero diff** (v2026.11.03, 251/18); security classes 12; base REST controllers 36. **Build set:** the 1.2.26 oOS set (**30 files**) + the superseded `nvoos-saas-controller-v0.3.0.zip` removed; 1.2.27 stays as the fallback. OI-11 advanced (five packages published; `latest` dist-tag residual); OI-14/OI-15 updated; OI-17 opened.
- **1.2.27 pass** — `docs/project/plans/1.2.27-docs-catch-up.md` (PRs **#8535–#8556**, 16 PRs each with its own trunk commit + 9 build commits, window from the 1.2.26 catch-up merge `c873619bef`; 25 commits, 194 files, +19,674/−4,833): **Proposal 174 (polyglot boundary, Phases 0–5)** — PHP `lib/core` stays the shared kernel and other languages join only as clients, gateways, tool packs and sidecars over the MCP wire, documented in the new `.context/polyglot-boundary.md` and the 96th skill; the Astro Bridge's private client is extracted as `@nvdigitalsolutions/nvoos-mcp-client` **0.1.0-alpha.1** (TS) and `nvoos-mcp-client` **0.1.0a1** (Python) on shared conformance vectors with the bridge's test as the oracle, `nvoos-tool-types` **0.1.0-alpha.1** generates committed TS types, and `addons/nvoos-mcp-tool-pack` **0.1.0-alpha.1** authors its own tools (addons **33 → 34**); Phase 0 adds `bin/check-npm-parity.php`, a `packages/` licence-boundary scan and `--provenance` publishing. **Gmail** gains `noise_filter`, date bounds, `exclude_domains`, `has_attachment`, the Pro **`get_gmail_threads`** batch read (+1 Pro), optional `query`, `inbox_and_sent` and `wp_mcp_ai_gmail_not_found`. The **agentic loop** gains a wall-clock budget (partial results, no orphaned tool calls) and `lib/core` deadline parity; the **Pro scheduler** moves the async-runner opt-out to `init()`, raises `set_time_limit()` only upward, and adds a 240 s run lease + heartbeat. **Release tagging** gains `target_commitish` in nine steps, and react-router/i18next advisories are cleared with vendored/bundled copies refreshed. New scope rules executed: **in-window `@since` correction is narrow and mechanical** — 10 × `1.2.28` (Pro schedule manager ×7, Pro Gmail client ×1, REST controller ×2) corrected to the shipping 1.2.27 in a leading commit, while `lib/core` 3.0.0 and the `bin/` tooling's 2.9.0 are recorded package/script conventions; **the introducing PR can skip skill-count bookkeeping** — #8546 bumped `.github/copilot-instructions.md` to 96 but left `AGENTS.md` §1 (also stale at 85 in the coding-time paragraph) and the README repo map at 95, so the pass folded both in and listed the polyglot skill; **a bundled mirror can lag an in-window skill edit** — `includes/bundled-skills/design-pro-schedule-manager/` was missing #8552's paragraph and was re-synced byte-identical; **the other three in-window skill edits were diffed against the code and were current** (git-ops and sdk-v2 additions match the Phase 0–5 gates and the SDK v2 dialect). **Tool count +1 Pro** (~360/~1,403/~1,763) with a zero-diff base registry; the new packages and tool pack are wire-side and described, not counted. **Model catalog zero diff** (v2026.11.03, 251/18); security classes 12. **Build set:** the 1.2.25 oOS set (**30 files** — 9 root + 2 optional-components + 19 toolkit-addons) removed, 1.2.26 kept as the fallback; every `build/nvoos-*.zip` matched its in-tree header except the one in-window rebuild (docs-hub, react-router). npm: no existing package version moved (OI-11 unchanged), three new alpha packages; Rust: zero diff.
- **1.2.26 pass** — `docs/project/plans/1.2.26-docs-catch-up.md` (PRs **#8479–#8533**, 55 PRs — 53 with their own trunk commit — + 6 build commits + 1 direct commit, window from the 1.2.25 catch-up merge `4d7ef608e9`; 60 commits, 773 files, +29,177/−4,921): **Proposal 171** (bridge product architecture — the free Forge Bridge stays GPLv3/standalone and the Astro Bridge is a separate proprietary product, with security never the paid difference), the **shared form-ingress core** `lib/forms-core` (MIT, 50 files, nine gates over one `Verdict`, four ports, purity + licence-boundary gates, its own suite in `lib-suites`), **Astro Bridge 1.1.3 → 1.3.0** (form submissions into a private `nvoos_submission` CPT, trusted-proxy-only forwarding headers, `Sec-Fetch-Site` rejection, `Retry-After`/`RateLimit`, unified audit hook), **Forge Bridge 0.3.4 → 0.4.0** (idempotency + 256 KB body cap), **Proposal 172 Phase 0** (composition vocabulary, pinned composition tier, brand-contract gate; `nvoos-design-import`'s contrast audit gains a `missing` bucket), the **ECA Directory** launch for The British School in Colombo (managed tier, canonical `/activities` URLs, server-build prerendering of every route, structure gate), the **Laravel adapter relicensed proprietary** (125 headers, `LICENSE.txt`, boundary gate, depth-1 snapshot mirror, never Packagist), **two PHP floors** (plugin 8.1, `lib/*` 8.2), the **mirror rebuild** (depth-1 snapshot commits everywhere, `tag-nvoos-release.yml`, commit-identity gate, nvoos-core strip-regex fix), and **folder-README docs + CI**. New scope rules executed: **a stacked merge has no commit of its own** — #8482 (F-2…F-6) merged into #8481's branch and was verified by content presence (Forge Bridge 0.4.0 with `Idempotency-Key` and the 256 KB cap), while #8501 is the alpha→main squash sync (build-classified, no production table); **a new package's own version line is not an OI-1 group** — the window's 37 `@since 0.1.0` tags are all inside `lib/forms-core`, so nothing was corrected; **a catch-up can push a skill over Zed's 100 KB load limit** — the astro-forge note took SKILL.md to 100,471 B mid-pass and was moved to `reference/form-bridge.md` (99,845 B), recorded under OI-14; **in-window skill updates were not current again** — the three skills updated in-window (astro-forge ×4 edits, astro-storefront, git-ops) were each diffed against the code, and the pass reconciled five: astro-storefront (the 1.3.0 trusted-proxy requirement was missing and is upgrade-blocking), astro-forge, laravel-runtime (adapter now proprietary + 8.2), wporg-submission (`check-wporg-compliance.php` was unknown) and forge-deploy (hand-deploy/server-build references). **Zero plugin diff:** `includes/`, `addons/pro/`, `assets/` and `tests/` have no changes, so tool counts stay ~360/~1,402/~1,762 and addons stay 33 with no new entry (Astro Bridge 1.3.0 is the only `addons/` version move). **Bundled mirrors:** none of the five changed skills has a bundled copy — no re-sync owed (a first after five consecutive stale passes). **Build set:** the 1.2.24 oOS set (**30 files** — 9 root + 2 optional-components + 19 toolkit-addons) removed plus the superseded `nvoos-astro-bridge-v1.1.3.zip` (the in-window 1.3.0 ZIP took its place); every other `build/nvoos-*.zip` matched its in-tree header. npm: no package version moved; Rust: zero diff.
- **1.2.25 pass** — `docs/project/plans/1.2.25-docs-catch-up.md` (PRs **#8344–#8477**, 127 trunk PRs + 14 build commits, window from the 1.2.24 catch-up merge `3e890f9851`; 1,043 files, +228,381/−1,653): the **scoped database access toolkit** (Proposal 167 — 13 Pro `db_*` tools, `addons/pro/lib/database` kernel, `includes/database` gate/adapters, `WP_MCP_AI_Db_Runtime` as the single PHP 8.2 gate, lexical SQL admission, principal-resolved scopes, two-phase writes), **Mailjet in Remote Sites** (`mailjet_mcp`, no default endpoint, shipped Streamable-HTTP bridge, `list_mailjet_connections`), the **largest 164 wave yet** (**317** new `lib/core` tool classes: Cloudways **60/60**, regulatory 50, chat channels 59, orchestration 39, calendar 37, ecommerce 28, GTmetrix 27, math 9, database 13, plus `OrderStore`/`ProductCatalog`/`CustomerDirectory`/QuickBooks reader), the **media-worker math group** (3.4.0 → 3.7.0), **Design System 1.0.0 → 1.0.1** shipped to wp.org, **ten Astro skills** (85 → 95), and **Proposals 168/169/170** (A2A, wp.org brand ops, PHP floor stays 8.1). New scope rules executed: **a MERGED PR is not trunk presence, and a stacked merge is not a stranded commit** — #8441/#8443/#8448/#8460 merged into feature branches and reached trunk inside #8444/#8449/#8454/#8459; each was verified by **content presence** (`GenerateTruthTableTool`, `RenderMathEquationTool`, `SolveEquationTool`, `WoocommerceProductsTool`), so no cherry-pick was owed. **In-window `@since`: nothing to correct** — the window's **31 × `1.2.25`** match the shipping version and every other new tag is a recorded convention (`lib/core` 3.0.0/3.2.0 and its Database group 2.6.0/2.7.0, the Pro database kernel 3.1.0, `lib/laravel-adapter` 1.0.0–1.7.0 and the dominant 1.2.0 family, Design System 1.0.0/1.0.1). **The partial-version-bump rule fired** — #8444 bumped the worker 3.4.0 → 3.5.0 and updated `src/index.js`, then #8447 → 3.6.0 and #8449 → 3.7.0 updated only `package.json` + `WORKER_VERSION`, so both health payloads still reported 3.5.0; fixed in-pass (the v1.1.95 class) and the **ADDON_INVENTORY row that still read 3.4.0** corrected in the same pass. **Tool count moved +14 Pro** (~360 + ~1,402, ~1,762) even though the registry file has zero diff — the delta lives in `addons/pro/mcp-ai-wpoos-pro.php`, and the **kernel is deliberately not `lib/core`** because a base+pro install has no `lib/` directory; the 317 package classes stay described-not-counted (dual-layer rule). **Bundled mirrors were stale again** — **14** Zed/bundled pairs drifted (5 pre-dating this window), all re-synced byte-identical, including the plugin `SKILL.md` + `RELEASE-NOTES.md` pair. **Description budget** re-summed at **45,658 B / 46,000** after the ten Astro additions — **342 B headroom**, recorded as OI-15; no description was trimmed and **no skill was added by this pass**. **Skill size watch** updated: `mcp-ai-wpoos-test-suite/SKILL.md` is **98,685 B** (+1,612 in-window; ~1.3 KB under Zed's limit) — OI-14 stays open with the new figure. **Build set:** the 1.2.23 oOS set (**27** files — 6 root + 2 optional-components + 19 toolkit-addons) removed, 1.2.24 kept as the fallback, and **four superseded addon artefacts** removed (31 files total): `nvoos-design-system-v0.3.0.zip` + `v1.0.0.zip` because **1.0.0 never published** (1.0.1 is the shipped label), plus `nvoos-crocoblock-ds-v0.1.0.zip` and `nvoos-funiq-bridge-v1.0.0.zip` — orphans of folders **renamed** in #6810/#7306, found by this pass's ZIP-vs-in-tree version audit. **Distribution:** no `packages/*/package.json` moved in-window, but the registry check confirms **OI-11 still open** — `@nvdigitalsolutions/nvoos-audio`, `-dom-batcher` and `-slash-commands` are `0.1.0-alpha.4` in-repo while the registry serves `alpha.3` (`nvoos-sse-client` is in sync at `alpha.4`); the Rust app has zero in-window diff. **KB facts refreshed** (`Spec current as of v1.2.25`, ~1,762 / ~360 / ~1,402) with both CG-AI-platform mirrors byte-identical.
- **1.2.24 pass** — `docs/project/plans/1.2.24-docs-catch-up.md` (PRs **#8238–#8342**, 100 trunk PRs + 14 build commits, window from the 1.2.23 catch-up merge `234f2e893d`; 2,723 files, +99,891/−1,116 — most of the line count is the tree-wide SPDX sweep): the **cross-language documentation and licence contract** (Proposal 166, P8–P12 — one `SPDX-License-Identifier` per first-party TS/JS/Astro/Rust file, a purpose header (`@fileoverview` / `//!`) sized by file class, **2,237** insertions across **2,247** files, a committed `.github/docs-scopes.json` (13 scopes), a **2,078-file** purpose-header budget ratchet, `bin/check-file-docs.php` + `bin/check-license-boundary.sh`, and a `Docs Contract` workflow whose PR gate is **new-files-only**), the **Laravel production-toolkit parity** wave (164 — document family incl. a tiered renderer with a declared fidelity class, a QMS lifecycle, the docs corpus ×5, OKF 2/2, stream-copy audio, transcription, tus uploads, file-identity migration for package-only installs, memory provenance; **CRM 13/13, ECA 22/22, F&B 21/23**), the **media worker composition** (xfade/acrossfade with cumulative offsets, Ken Burns), the **forge band-row** measurements (content box, comparison matrix, per-device lane tracks, measured-structure vision channel, band-box gate), **managed-site publication gate** (165) plus `/manage` embedded CMS and proxy sign-in, and the **DeepSeek `max_completion_tokens` / remote-WP SKU** fixes. New scope rules executed: **two uncovered PRs joined the window** (#8235/#8236 merged before the previous catch-up merge, inside its tree but absent from its changelog — grep the previous notes for the PR number, not just the tree diff); **in-window `@since` correction** was 20 × `1.2.23` in three files (ability registrar ×3, transcript repository ×15, its test ×2) → `1.2.24`, while the window's **11 `1.2.24` tags were already correct**; `lib/core` 2.4–3.0 and adapter 1.3.0/2.6.0 are package tags and `bin/` 3.0.0 a generator template (recorded, not corrected). **Zero plugin-registry and zero catalog diff** — every new tool is a `lib/core` class (dual-layer, described not counted), so base/Pro stay ~360/~1,388/~1,747; addons stay **33** with no header move (Media Worker 3.4.0 in all three version strings). **Bundled mirrors were stale again**: three of the 13 updated skills (`design-product-research`, `wp-abilities-api`, `wp-plugin-bootstrap`) have bundled copies and were re-synced byte-identical; the other ten are not in the curated bundled set. **In-window skill edits were not current**: `laravel-runtime` had zero coverage of the largest Laravel tool wave to date (new `reference/laravel-toolkit-parity-164.md` + a §21 pointer, SKILL.md kept at ~92 KB), and `ecosystem-port` gained the Pro→Laravel vs Pro→CG boundary note. Stale **1.2.22** build set removed (**27 files** — 6 root + 2 optional-components + 19 toolkit-addons; no `.sha256` pairs this cycle — the older "9 + 2 + 19 = 30" shape no longer applies). npm: no package version moved (OI-11 unchanged); Rust: SPDX-only diff.

- **1.2.23 pass** — `docs/project/plans/1.2.23-docs-catch-up.md` (PRs **#7947–#8233**, 264 trunk PRs + 21 build commits, window from the 1.2.22 catch-up merge `9d75437c8b`; 1,728 files, +224,425/−7,105): the **machine-principal** wave (Proposal 159 — `nvoos:machine-token` scoped PATs that refuse `*`/`any`, default-deny route guard, approvals, manifest vetoes, expiry channel/dedupe/ack/escalation), **estate scope, budgets and turn ceilings** (152/154 — tenant columns on token usage/rollup/traces/activity/files, `nvoos_budgets` + `BudgetGuard` at 429/503, server-side assistant resolution), **identity/access** (156/157 — magic link, Auth0 bearer, JIT allowlist, access digest, OIDC design), **security hardening** (189 — root key hashed with 423 refusals and `nvoos:root-key` break-glass, the `/ops` skill manager and its security pass, CORS/limits/lockout/SSE caps/security events), the **file registry** (162 — `nvoos_files` id/visibility/owner/slug, ULID basenames, private files readable only through the estate-scoped `GET /api/v1/files/{id}`), the **core tool surface** (`list_mcp_tools` over the live registry, `mcp_server_info`, assistant portability, `analyze_image`, OKF writer), **production-toolkit parity** (164 — image/document/video families on the worker, six video tools, **five worker defects fixed incl. an ffprobe `eval` RCE**, host-side `..` traversal, human-gated `publish_to_social`), **tool governance** (160/161 — four-batch readiness triage, dataset tools served on evidence, capability-flag vocabulary + CI gate, necessity gate on), the **WPCS ratchet** (`phpcs-budget.json` + `bin/phpcs-ratchet.php`; the old per-file gate hid ~3,000 errors / ~5,700 warnings) with the canonical-envelope class closed tree-wide, dashboards **10 → 7** on both runtimes, and the forge's measured chrome/band/ink wave. New scope rules executed: **no stacked merges** (264 log PRs, `gh` cross-check a strict subset — but the 45 PRs merged on 11-19 *after* the catch-up merge are in-window); **a shared-worktree WIP can conflict with trunk's own change** — an agent's uncommitted `video.js` merge-transition rewrite contradicted #8232's copy-only merge, so the pass preserved it in `git stash` (`agent-wip-videojs`) and left trunk's file in the tree rather than authoring their feature; **in-window `@since` correction** reduced to `1.10.0` ×2 in `includes/harness/class-wp-mcp-ai-necessity-gate.php` → `1.2.23`; **Pro module families recorded, not corrected** (`@since 1.2.8` ×14 schedule manager, `2.4.6` ×10 dashboards), as are `lib/core` 2.x / `lib/laravel-adapter` 1.x / `bin` generator 2.x tags; **bundled mirrors were stale again** — five skills updated in-window without `includes/bundled-skills/` (`design-elementor-template-kits`, `design-pro-schedule-manager`, `mcp-ai-wpoos-dictation-app`, `wp-action-scheduler`, `wp-rest-api`), re-synced byte-identical; **in-window skill edits were not current** — `laravel-runtime` had no machine-principal/estate/file/security coverage (new `reference/machine-principals-and-estate-scope.md`, SKILL.md trimmed back to ~92 KB), and `astro-forge` had no card-copy/list/ink-by-role coverage (added to `measured-chrome-and-band-fidelity.md`). **Zero plugin-registry and zero catalog diff**: base/Pro stay ~360/~1,388/~1,747 while **62 new `lib/core` Tool classes (3 abstract)** are dual-layer, described not counted; addons stay **33** with no header move (Media Worker 3.4.0 in all three version strings); sub-projects moved in-window (forge-bridge 0.3.4, astro-forge 0.3.0) and stay flagged-not-edited. Stale **1.2.21** build set removed (30 files — 9 + 2 + 19); every `build/nvoos-*.zip` matched its in-tree header, so no superseded addon ZIP existed. npm: no package version moved (OI-11 unchanged); Rust: Cognition gained hand gestures at 0.4.0, reported not republished.
- **1.2.22 pass** — `docs/project/plans/1.2.22-docs-catch-up.md` (PRs **#7826–#7940**, window from the 1.2.21 catch-up merge `097a259ff2`; #7840 merged into `feat/console-org-teams` and reached trunk inside **#7842**, #7848 merged into `fix/forge-turnstile-token-required` and reached trunk inside **#7846**, both verified by content presence rather than a MERGED badge): the **Laravel admin parity** wave (Proposal 149 — two-layer single-writer settings with operator/tenant ownership, the whole WordPress settings catalogue ported, `bin/check-endpoint-wiring.php` catching **seven** providers whose adapters read a different key than the surface writes, toolkit settings gaining the save path and the display half, **12 → 21** manifests, the security tab re-tiered **29 of 74** fields into eleven sections, plain-text settings descriptions, and the operator panel: health probes, audit trail, personal access tokens, estate credentials, read-only catalogues, an ISO 27001 asset register, compliance exports, bounded conversation import, scheduler liveness, estate scoping), the **OTLP routing export and token-accounting** cluster (#7929–#7939 — per-hop attribution, retention-bounded metrics, at-least-once export keyed on a per-event id, watermark schedule, bounded retry, fleet jitter, gzip, a scraper gauge, recorded token usage, retention clamped to the rollup, daily rollup), the **Laravel model catalogue** (#7925–#7927 — `nvoos_model_configs`, 251 rows keyed `(provider, model_id)`, same-provider fallback retries, catalogue limits, and the discovery that `setTokenBudgetManager()` had never been called), **WordPress's last console contracts** (090-n/090-p — `mcp-ai/v1/org/teams`, `/features` `endpoint_urls` via a registry that refuses private resolutions and pins with `CURLOPT_RESOLVE`, encrypted connected-app tokens, manifest at `gaps=[]`), **NV oOS WiFi 0.1.0** (Proposal 150 Phase 0 + `bin/check-domain-purity.php`), the **QuickBooks** OAuth/bearer rewrite, the **AJAX dispatch guard** (260 dead dispatches, two production defects), and toolchain moves (ESLint 9 / plugin v25, Node 18 dropped, patched overrides). New scope rules executed: **an in-window `@since` can name a version that will never ship** — 14 tags read `1.2.23`/`1.2.24` (plus two `.context/rest-api.md` stamps) and were corrected to `1.2.22` in a dedicated commit; the mechanical detector is `git diff -U0 <prev>..HEAD -- '*.php' | grep "^+.*@since"` tallied with `@since +` (three tags used three spaces); the addon-local `@since 0.1.0` ×50 is correct, not a group. **Stacked merges recurred twice** (#7840 → #7842, #7848 → #7846). **Addon count moved 32 → 33** (`addons/nvoos-wifi` 0.1.0) with no other addon version change; the WiFi tool registers through `wp_mcp_ai_default_tools` and is **described, not counted**, so tool totals stay ~360/~1,388/~1,747 (registry zero diff). **The Laravel-side model catalogue is a generated mirror** (`bin/generate-laravel-model-catalog.php` → `docker/laravel/app-skeleton/resources/model-catalog.json`, 251/18, per-1M) while the plugin catalog stays v2026.11.03 — recorded as a Track B invariant. **In-window skill edits were not current again**: `laravel-runtime` absorbed Waves 0–2 mid-window but had no coverage of §60–§81, and `spa-rest-contract` had no org-teams/manifest/`endpoint_urls` coverage — both extended in-pass, along with `test-suite` (pattern 99, the AJAX guard) and `spa-ui` (ESLint 9 flat config). Skill descriptions untouched (44,375 B of the now-enforced 46,000 B budget). Stale **1.2.20** build set removed (30 files — 9 + 2 + 19); every `build/nvoos-*.zip` matched its in-tree header, so no superseded addon ZIP existed (the in-window AI-platform v2.0.0 and comic-reader v0.5.0 ZIPs are new names).

- **1.2.21 pass** — `docs/project/plans/1.2.21-docs-catch-up.md` (PRs **#7692–#7824**, 129 trunk PRs + 18 build commits; #7711/#7712 merged into stacked branches and reached trunk inside **#7713**, verified by `lib/core/src/Tool/Classroom/*` presence): the **090-K AI-safety harness port** (retrieval, citation verifier, reasoning trace, self-refine + trace store, tool router with RRF `K = 60`, output guardrail, guardrail prompt/block policy; four live defects fixed — `output_guard` never survived the profile sanitiser, no necessity delegate, unserialised preset weights, uncomposed guardrail prompt), the **090-M tool-readiness manifest** (223 classes, `ManifestToolRegistrar`, `Tool Readiness` CI — closes an allowlist at 55/223 and nineteen slug-colliding prompt stand-ins), **AI-safety defaults** (`pii_filter` + `prompt_injection_detector` log mode on; output guard / necessity gate / scored router off by decision), the **27-signal shared posture catalogue**, the **Laravel console surfaces** (workflow executor + triggers, shared MCP policy + MCP Apps, sealed-credential remote sites + QuickBooks Online MCP, command centre, token manager, slash commands, skills catalogue, OKF drawer, endpoint-availability contract), **13 classroom/ECA ports** + `generate_email_template`/`scope_memory`/`list_prompt_cues`/`enable_reasoning_mode`, the **PSR-12 gate over `lib/core`** (533-file reformat; 799 files 0/0), **forge materialize** + content snapshot + proxy/forms fallback, and the **Gemini 2.0 default sweep**. New scope rules executed: **the stacked-child rule fired again** (#7711/#7712 MERGED against feature branches, trunk merge #7713); **zero plugin-registry registrations and zero catalog diff** (all ports are core registry; #7824 is a default-value sweep, not a catalog edit); **bundled-skill mirrors were stale again** — #7703 updated the Zed `design-elementor-mcp-connection` (QBO section tagged v1.2.21) and `wp-security-secrets` (masked read / restore-on-write) without `includes/bundled-skills/`, re-synced byte-identical; **in-window skill updates were not current** — `laravel-runtime` was refreshed by #7732 mid-window but had zero coverage of the surfaces that landed after it (remote sites, MCP Apps, token manager, command centre, slash commands, tool readiness), extended in-pass, and `spa-rest-contract` gained the endpoint-availability contract. **New distribution-sync rule** (npm registry vs `packages/*` versions, Rust mirror commit vs `examples/nvoos-dictate`, lockfile spec parity): the npm republish for the three drifted packages attempted and **failed `E404`** on the `@nvdigitalsolutions` scope, `nvoos-design-import` 0.1.0 reported as outside the alpha set, Cognition mirror verified already in sync (`57ce573a75`, release `nvoos-dictate-v0.4.0`). Tool count unchanged (~360/~1,388/~1,747), skills 85 (in-place only), addons 32, catalog v2026.11.03, stale 1.2.19 set removed (30 files).

- **1.2.20 pass** — `docs/project/plans/1.2.20-docs-catch-up.md` (PRs **#7582–#7690**, 87 merged PRs + 1 direct release commit + 2 direct forge commits + 18 build commits): **generative-media capability registry** (Proposal 141 — `includes/data/media-model-catalog.json` v1.1.0 drives the media-tool schema enums; **+2 base tools** `media_model_capabilities` / `enhance_media_prompt`, #7598/#7615); the **Pro toolkit manifest engine** (090-B 4.1–4.7 — commerce/documents manifests, `nvoos_toolkit_records`, identical WordPress/Laravel `mcp-ai-pro/v1/toolkit-manifests` envelopes, console screens, research/consolidate/import, route-collision fix, #7619–#7663); **commercial entitlement + read-only profile** (090-b 5.1–5.4 — `ProPlanCatalog`, `LicensedProEntitlement`, the `X-WP-Nonce` shim deleted for `X-CSRF-TOKEN`, `ReadOnlyToolGuard`, #7664–#7666); the **Laravel runtime parity stack** (090-b/f/g — admin, WP-role auth, profession catalogue + versioned cache, teams, content store, shared `JsonPaperStore`, project-management writes, **eight `nvoos_*` tables as migrations**, `save_profession` real write, `#7610–#7679`); **OKF hardening** (Proposal 145 — 19-case parser + 36-case reader corpora, differential parity, `concept_links()`, BOM strip, #7677–#7687); **CCT field-sync healing** (EZuite/FlowHub/Shopify — throttled dedupe, highest-ID canonical, Factory rebuild, schema 1.10.1, #7590/#7592) and **ICS sidecar gating** (#7582); app-side **Service Exchange** (Proposal 143), **Cognition v0.4.0**, and the **Astro Forge fidelity wave**. New scope rules executed: **a MERGED PR is not proof of trunk presence** (#7674/#7675/#7676 were merged into feature branches; #7679 is the missing trunk merge) — confirmed via `git log <prev-catchup>..HEAD --grep "#<n>"`; **another agent's uncommitted work was excluded** (Cognition 0.5.0 + MJML edits were unstaged while `HEAD` shipped 0.4.0; the pass staged explicit paths only and never described them); **tool count moved +2 base** (~360/~1,388/~1,747) while the `lib/core` ports and toolkit manifests were described-not-counted (dual-layer rule); **skill count was already 85** in `AGENTS.md` / copilot-instructions / README — verify-only, no fold-in; **description budget re-validated** at **47,759 B / 92 skills** (~2.2 KB headroom, no trimming); **the Laravel runtime skill was stale after its own introducing PR** — it predated the Phase 5 entitlement/CSRF/read-only surfaces and the Paper Store/tables/MJML work, so the catch-up updated it rather than assuming an in-window skill edit was current (the v1.1.88 rule); **OI-1 group 69** recorded (`@since 2.6.0` ×3 in the new Pro toolkit classes — the established Pro 2.6.0 family) with the CCT `@since 1.10.1` **schema-version** tags noted as a local convention; `@since 1.2.20` ×7 is correctly pre-tagged. Model catalog **v2026.11.03 unchanged** (zero diff; the media-model catalog is a separate generative-media registry), addons **32** (unchanged), skills **83 → 85**, and the stale **1.2.18** build set removed (30 files — 9 + 2 + 19); every `build/nvoos-*.zip` matched its in-tree header, so no superseded addon ZIP existed.

- **1.2.19 pass** — `docs/project/plans/1.2.19-docs-catch-up.md` (PRs **#7531–#7580**): security-led window — **one canonical client-IP resolver** behind the new `wp_mcp_ai_trusted_proxies` filter (#7570 — 17 duplicated `get_client_ip()` implementations collapsed, `REMOTE_ADDR` authoritative, `X-Forwarded-For` walked right-to-left, `HTTP_CLIENT_IP` no longer read), **public write routes must authorize their target** (#7571 — the workflow webhook fails closed with `503 trigger_not_configured` instead of skipping HMAC, outbound booking rejects unpublished links, and a repo-wide `check-public-write-routes.php` gate reviews every `__return_true` write route), and `nvoos-forge-bridge` **0.3.1** from the wp.org T2 review (#7569); **SPDX licence headers on every source file + `bin/check-license-boundary.sh` + `license-boundary.yml`** (#7545 — 26 GPL declarations inside the MIT `lib/core` package and 9 GPL grants on Pro code corrected, and `.gitattributes` now `export-ignore`s `addons/pro/` so GitHub source ZIPs stop shipping the proprietary tree); the **Astro Forge managed tier + vendor-agnostic band extraction** (Proposals 135–137, app-side) with a managed deploy tree that ships its runtime deps behind a blocking boot gate; **EZuite CCT** descriptive columns (#7575); vendored Pro deps refreshed (#7580). New scope rules executed: **zero tool registrations** (the registry diff is the SPDX insert only) and **zero catalog change**; the **A5 skill fold-in was owed** again — #7562 added `nvoos-forge-deploy` and updated `AGENTS.md` + copilot-instructions to 83 but **not the README repo map** (82, no name); the **Zed description budget was at 50,590 B**, only ~400 B under the documented 51 KB drop point, so four of the largest NV-authored descriptions were trimmed to **49,972 B** (repo 46.4 KB + global 4.2 KB) with the bundled `dictation-app` copy re-synced byte-identical; **in-window skill edits verified current rather than assumed** (test-suite pattern 93, wporg target-authorization, perf-audit authoring mechanics, git-ops worktree traps all present); the window's only new release tag is `@since 1.2.19` ×5 in `helpers.php`, **correctly pre-tagged**, so **no new OI-1 group**; `lib/core`'s `@package … @since 1.0.0 / 2.0.0` SPDX tags are package convention, not plugin releases. Tool count **unchanged** (~358/~1,388/~1,745), skills **82 → 83**, addons **32** (unchanged), catalog unchanged, and the stale **1.2.17** build set removed (30 files — 9 + 2 + 19) plus the superseded `nvoos-forge-bridge-v0.3.0.zip`.

- **1.2.18 pass** — `docs/project/plans/1.2.18-docs-catch-up.md` (PRs **#7446** + **#7458–#7529**): the **PHP 8.1 baseline** (7.4 → 8.1, `WP_MCP_AI_MIN_PHP`, composer, Site Health) with **`lib/core` typed to PHPStan 8** and a **tool-schema contract CI gate** (446 tools), plus the packaging-parity fix (the combined build now ships `lib/`; GitHub's Download ZIP matches it — `export-ignore`/`.distignore` re-anchored) and the guzzle 7.15.2 vendor resync; **Proposal 129** (+10 Pro CRM admissibility tools + the signed `mcp-ai/v1/crm/unsubscribe` route); the **Astro Forge design-rebuild engine** (Proposal 114, app-side, with the `nvoos-forge-bridge` form bridge/redirects and 0.1.0 → 0.3.0); the shared `packages/nvoos-design-import` 0.1.0; the new **QuickBooks Desktop MCP** (Proposal 113) + its skill; the **Cognition memory layer**; gateway **0.3.2** + claude-gateway-plugin **0.1.1**; and the CI-enforced **knowledge-base facts** refresh. New scope rules executed: the **#6787 uncovered-PR rule fired once** (#7446 merged 15 minutes before the #7447 catch-up and the [1.2.17] changelog never covered it); a **pre-staged `[Unreleased]` block** (#7529 + #7490) was converted into the dated section and extended — #7529's own entry documented only the packaging fixes, so the pass added the PHP-floor, typed-engine and contract-gate content; the **A5 skill fold-in was owed** (a new `mcp-ai-wpoos-qb-desktop` never touched AGENTS.md / copilot-instructions / README → 81 → 82); the **Zed description budget was re-checked** (43.5 KB after the addition); the **bundled plugin-skill pair stayed byte-identical** and the RELEASE-NOTES companion gained v1.2.18 on both copies; the **ADDON_INVENTORY gateway row was factually stale** (0.3.1 vs the shipped 0.3.2 — #7446 never updated it) and the **README PHP badge still read 7.4** after the floor raise. OI-1: new **group 68** (+22 × `@since 3.3.0` across the Proposal 129 CRM files — the 3.2.0-family precedent, group 16). Tool count **+10 Pro** (~358/~1,388/~1,745), skills **81 → 82**, addons **32** (two version moves), catalog unchanged, PHP floor 8.1, and the stale **1.2.16** build set removed (30 files — 6 + 3 + 2 + 19).

- Plan templates: `docs/project/plans/v1.1.58-docs-catch-up.md`,
  `docs/project/plans/v1.1.59-docs-catch-up.md`,
  `docs/project/plans/v1.1.83-docs-catch-up.md`,
  `docs/project/plans/v1.1.83-post-docs-catch-up.md`,
  `docs/project/plans/v1.1.84-docs-catch-up.md`,
  `docs/project/plans/v1.1.85-docs-catch-up.md`,
  `docs/project/plans/v1.1.86-docs-catch-up.md`,
  `docs/project/plans/v1.1.87-docs-catch-up.md`,
  `docs/project/plans/v1.1.88-docs-catch-up.md`,
  `docs/project/plans/v1.1.89-docs-catch-up.md`,
  `docs/project/plans/v1.1.90-docs-catch-up.md`,
  `docs/project/plans/v1.1.91-docs-catch-up.md`,
  `docs/project/plans/v1.1.92-docs-catch-up.md`,
  `docs/project/plans/v1.1.93-docs-catch-up.md`,
  `docs/project/plans/v1.1.94-docs-catch-up.md`,
  `docs/project/plans/v1.1.95-docs-catch-up.md`,
  `docs/project/plans/v1.1.97-docs-catch-up.md`,
  `docs/project/plans/v1.1.98-docs-catch-up.md`,
  `docs/project/plans/v1.1.99-docs-catch-up.md`,
  `docs/project/plans/1.2.11-docs-catch-up.md`,
  `docs/project/plans/1.2.16-docs-catch-up.md` (this pass — the
1.2.16 pass over PRs #7364–#7393: the deep-research reliability wave (#7376/#7377/#7384 — validation gate, measurable depth, staged evidence, richer diagnostics, **+3 base tools** `research_status`/`research_result`/`research_cancel`, the new `deep_research_model` setting + `gpt-5.6-sol` fallback, and the shared `WP_MCP_AI_Tool_Research_Completion` trait across the ten Pro research tools), the abilities-bridge MCP-adapter interop (#7383 — raw `WP_Error` passthrough + pessimistic `destructiveHint` mapping, verified live), the gateway OAuth/ChatGPT go-live (#7371–#7375/#7381 — `GATEWAY_OAUTH_DEFAULT_SITES`, underscore tool names, gateway **0.3.0** + the OpenAI challenge route; Proposal 099 Phases 0–4 live) with the **new `chatgpt-gateway-plugin` addon 0.1.0** (Proposal 101) + chatgpt-plugin 0.2.0 (#7379), the dictate → **NV oOS Cognition v0.3.0** rebrand + first-party console window + screen OCR (sub-project, #7380/#7382/#7385–#7387, Proposals 100/102/103), the forge-bridge wp.org pre-submission (#7388 — POST-only verify, `edit_pages` minting, 30/30) + standalone framing (#7390) + forge npm 0.1.1 dist bins (#7391) + the public mirror, the Zed skill-catalog description-budget slimming (#7378), the npm-deprecate workflow, the glob 9/11/13 → 14.0.2 overrides (#7367), and the dictate release fix (#7364). New scope rules executed: the #6787 uncovered-PR rule fired **three times** (#7364/#7365/#7367 merged 09:30–09:31Z, 6–7 min before the #7368 catch-up merge, and the 1.2.15 changelog never covered them — cross-check the changelog for PR numbers during orientation, the tree diff alone misses them); direct commits (the dictate PTT fallback engage+revert — net-zero, the forge mirror, the npm-deprecate workflows) join the window without PR numbers; the gateway row's version column had lagged through 0.2.0 (pre-existing drift) while the in-window #7381 set 0.3.0 — corrected in-pass with the ChatGPT Plugin 0.1.0 → 0.2.0 in-window bump. Proposals README 100/101/102/103 registration stays deferred (another agent's staged 097 entry). OI-1: group-38 extension (+5 `@since 1.2.0` in the new `trait-wp-mcp-ai-tool-research-completion.php` — the Pro research folder's 1.2.0 trait family) + new group 66 (+12 `@since 1.2.0` in-window in base `class-wp-mcp-ai-tool-deep-research.php`; convention note: the three new research-* tools' `@since 1.1.0` ×3 mirror the sibling file's family). Tool count +3 base (~358/~1,378/~1,735), skill count 81 unchanged (in-place updates only), zero catalog diff (#7376 is a settings default), addons 30 → 31, and the stale 1.2.14 build-set removal (30 files — 9 + 2 + 19))

Preceding windows:
  `docs/project/plans/1.2.17-docs-catch-up.md` (this pass — the
1.2.17 pass over PRs #7395–#7445: the Astro storefront content & checkout
wave (Proposals 104–108 — runtime hardening + theme policy + `content_*`
MCP slice + Q6 component library + checkout/cart hardening), the embedded
checkout via the Store API (Proposal 110) with the prod-trace fixes + the
native→Woo catalog migration (Proposal 112, Woo-owned catalog, bridge
1.1.3), the Cognition Document OCR pipeline + DeepSeek-OCR tier (Proposals
109/111, sub-project), the November 2026 Track B model-catalog refresh
(v2026.11.03, 251 models, #7416/#7417/#7440), gateway 0.3.1 + the new
`claude-gateway-plugin` addon 0.1.0 (#7444/#7445), and the Pro Schedule
Manager Runs & Reports + fleet card (#7411/#7412). New scope rules
executed: a **feature-branch PR** (#7417 — merged into
`feat/model-catalog-november-2026`, tree reached alpha-working inside
#7416's merge) classifies with its parent PR; the **astro-bridge ZIP
supersession** (4 files — v1.0.1/v1.1.0/v1.1.1/v1.1.2 removed once v1.1.3
built, the v1.2.2 docs-hub completion precedent); the **1.2.16 pass's
bundled-RELEASE-NOTES miss** (the Zed plugin-skill companion gained the
v1.2.16 section but the base-bundled copy stayed on v1.2.15) and the
**pre-Cognition-rebrand bundled dictation-app copy** (two windows behind)
were both byte-identical re-synced in-pass; FOR_REVIEWERS drift corrected
(Funiq Bridge 1.0.0 → NV oOS Astro Bridge 1.1.3, MCP Gateway 0.1.1 →
0.3.1, 31 → 32 addons + the four missing addon rows); the README repo-map
addons row 30 → 32 (the 1.2.16 pass had left it at 30 — the #7019-type
lower-surface drift). OI-1: new group 67 (+1 `@since 1.2.0` in
`addons/pro/includes/rest/class-wp-mcp-ai-pro-schedule-rest-controller.php`
#7412 — the file's 1.0.0 family). Tool count unchanged
(~358/~1,378/~1,735), skill count 81 unchanged (in-place updates only),
addons 31 → 32, and the stale 1.2.15 build-set removal (30 files — 9 + 2
+ 19) + the superseded astro-bridge ZIPs (4 files))

Preceding windows:
  `docs/project/plans/1.2.15-docs-catch-up.md` (executed — the
1.2.15 pass over PRs #7308–#7363: Astro Forge Phases 0–4 (#7335–#7344, Proposal 096 — the MIT-licensed `examples/nvoos-astro-forge` generator, the 29-tool `/mcp` surface, and the new standalone `plugins/nvoos-forge-bridge` 0.1.0 sub-project), the Proposal 098 design-language import (#7331/#7334 — open-world `design_*` tools, bridge draft/publish products), the Proposal 095 completion (#7318/#7320/#7322/#7323/#7325 — CMS/ops slices + NDS DTCG round-trip + the Design tab + the bridge SPA MIT carve-out), console site-title branding + Records remote browsing (#7321/#7324/#7326/#7327/#7330), the npx-bridge manager-session bootstrap (#7328, 0.1.0-alpha.5), the gateway registry publish (#7345–#7349 — version-marker fix, `PUBLIC_SITE_SLUGS`), Proposal 099 + the PKCE e2e harness (#7361/#7362), the dictate release fixes (#7351/#7353/#7354/#7356 + main twins #7352/#7355/#7357), and the dependency sweeps (#7308/#7311/#7360). New scope rules executed: the #6787 uncovered-PR rule (#7308 — merged 13 min before the #7309 catch-up); main-line twins build-classified; a worktree branch-switch mid-pass → the linked-worktree recipe (`git worktree add -b … origin/alpha-working`, edit there, never the shared tree); the proposals-README registration stays deferred when the shared file carries another agent's uncommitted edits. A5 fired again: the README repo-map skill row was 76 while AGENTS.md/copilot-instructions were 81 in-window — the fold-in owed (plus the missing five names); FOR_REVIEWERS 76 → 81. Skill reconciliations beyond frontmatter: the #7336 client-scrub touched only the Zed copies — the six bundled copies of design-crm/design-email-marketing/design-seo-content (base + CG-AI platform) still carried client identifiers, the scrub ported in-pass (base pairs byte-identical); and the dictation-app skill gained the v1.2.15 release-pipeline hardening bullet (tauri CLI + softprops, conditional Apple signing env, tag-tree workflow evaluation, the Windows exe job). The 1.2.14 pass's v1.2.2 "demotion" had left the full entry in the Release History (13 full entries + the table row) — this pass removed BOTH v1.2.2 and v1.2.3 full entries to restore the 12-row invariant. OI-1: group-35 extension (+2 `@since 0.2.0` in the new `class-nvoos-nds-dtcg-importer.php` while the addon ships 0.3.0; the in-window NDS admin-page/plugin additions carry no tags — recorded as an addon-level missing-tags note) + a sub-project convention note (`plugins/nvoos-forge-bridge` carries no `@since` tags — own track). Tool count unchanged (~355/~1,378/~1,732), skill count 79 → 81, zero catalog diff, no addon bumps, and the stale 1.2.13 build-set removal (30 files — 9 + 2 + 19))

Preceding windows:
  `docs/project/plans/1.2.14-docs-catch-up.md` (executed — the
1.2.14 pass over PRs #7261–#7307: the Astro storefront + bridge rename + cookie-auth restoration (Proposals 092/095, #7274–#7307), F&B multi-connection Drive routing (Proposal 093, #7263/#7266/#7268), the gateway policy layer (Proposal 094, #7269 — addon 0.2.0), Google Workspace fallback + the settings grant (#7265/#7267), the commerce subtabs (#7262/#7264), the front-end asset-leak guards + OKF order fix (#7271/#7275), the dependency advisories (#7273/#7288), and three new skills (astro-storefront, git-ops, sdk-v2-server-ops — 76 → 79). Zero tool-count change, zero catalog diff, no addon bumps (bridge rename 1.0.1 + gateway 0.2.0 recorded), and the stale 1.2.12 build-set removal (30 files))

Preceding windows:
  `docs/project/plans/1.2.13-docs-catch-up.md` (executed — the
1.2.13 pass over PRs #7239–#7260: the Dify parity gap-fill (#7246/#7247, Proposal 091 — the workflow DSL codec + routes + CLI + Pro SPA panel, prompt versioning lite, the `lib/core` ProviderRouter fallback chains with assistant-meta precedence, the `gen_ai.*` spans + opt-in OTLP exporter, the annotation store, and the +1 Pro `export_annotation_dataset` with the #7256 preset/manifest fold-in), the console pagination + loading states (#7239/#7255 — true totals, the `/approvals` pending-depth envelope, keep-previous-data busy states) and admin-only gating (#7259), `GET /mcp-ai/v1/session/me` + the Breeze cache integration + the console stale-nonce fix (#7257), the OAuth `rawurlencode()` + bare-URL fallback (#7240/#7242), the Drive auto-fallback (#7244), the Remote Sites assistant-scoping wave (#7258 — 12 families, CG-Pro mirrors), the OTLP endpoint deny-list (#7251), and Proposal 092 (#7260, docs-only). New scope rules executed: the `[Unreleased]` conversion (#7260's pre-staged docs entry); the RELEASE-NOTES "unreleased — post-1.2.12" section conversion + the Zed/base-bundled plugin-skill byte-identical re-sync (the in-window PRs touched only the Zed copy); the toolkit-audit class 11 addition. OI-1: group 60 extension (+1 `2.4.0` in the Pro remote-site-manager) + the CG-AI Embeddings `1.1.0` ×3 sub-project convention note; `@since 1.2.13` ×110 correctly pre-tagged in-window. Tool count +1 Pro → ~355/~1,378/~1,732, skill count 76 unchanged, zero catalog diff, no addon bumps, and the stale 1.2.11 build-set removal (30 files — 9 + 2 + 19))

Preceding windows:
  `docs/project/plans/1.2.12-docs-catch-up.md` (executed — the
1.2.12 pass over PRs #7205–#7235: the magic-login REST controller (#7206 —
unauthenticated-by-design with a named permission callback, CSPRNG tokens
hashed at rest, rate-limited; #7208 adds the settings subtab), the native
addon islands (Proposal 087, #7213 — the vendored docs-hub IIFE + the
`mcp-ai-pro/v1/okf/docs` adapter; the three addon sources gain island APIs
**without version bumps** — shipped ZIPs stay current, the inventory note
refreshed), the registry-backed tool picker (Proposal 088, #7221/#7232 —
per-tool `flags` + the `scope=all` tools-route opt-out), the console
Connections page (`mcp-ai-pro/v1/remote-sites`, #7220), the Commerce
console surfaces (Proposal 089, #7231), the tool-schema bounds sweep
(#7210 — 763 integer fields to the 2^53−1 ceiling, zero tool-count
change), the profession-meta/team-relink + records `restBase` fixes
(#7219/#7233), the settings-coercion + dark-mode + author-403 fixes
(#7215/#7224–#7226), and Proposal 090 (#7230, docs-only). New scope rules
executed: the two-set build retention convention (each pass removes the
N−2 artifact set — 1.2.12 removed 1.2.10 while 1.2.11 stays as the
fallback); the correctly-pre-tagged new file (`@since 1.2.12` ×6, #7210 —
no action); proposals 087/088/089/090 shipped **unregistered** in-window
(the pass owns the README registration — unlike #7203's 086); in-window
skill updates (spa-ui/spa-rest-contract/test-suite ×4 PRs) still left the
commerce wiring row + ToolPicker note + the three new controllers missing
— the pass extended both skills in-pass. OI-1: group 60 extension (+46
`2.4.0`) + group 40 extension (+4 addon-level `0.1.0`) + new groups 63
(`2.1.2` ×23 OKF-docs), 64 (magic-login controller — missing tags), 65
(`1.9.6` ×1 team-repository), zero tool-count change, zero catalog diff,
three skill frontmatter reconciliations (spa-ui, spa-rest-contract,
test-suite → 1.2.12) + the plugin ×3 + RELEASE-NOTES 1.2.12 section, and
the stale 1.2.10 build-set removal (30 files — 9 + 2 + 19))

Preceding windows:
  `docs/project/plans/1.2.11-docs-catch-up.md` (executed — the
1.2.11 pass over PRs #7189–#7203: the Velocity caching layers + REST
cache opt-in (#7197 — both Velocity `serve.mjs` apps gain the caching
contract with the default-deny proxy micro-cache + `NVOOS_PROXY_CACHE`
knobs; `GET /mcp-ai/v1/features` emits `public, max-age=60, s-maxage=60`;
the new `WP_MCP_AI_REST_Cache_Control` opts out of WP 6.9's authenticated
no-cache injection only for explicitly public responses), the SSE long-run
offload Phase 4b (#7199 — `WP_MCP_AI_Chat_Stream_Offload_Worker` +
`job_offload` event + the extended continuation snapshot; the
`content_format_templates` seeding deferred to `wp_loaded`), the Complete
Console login/sign-out/session gate (#7190/#7192/#7196), the front-end
REST bridge-provider fix (#7189 — eager-require + lazy `load_provider()`
seam + 501 `WP_Error` branches), the profession ballooning fix (#7191 —
counts-cache invalidation + slug-match seeder dedupe, mirrored to
CG-AI-platform), the dashboards `disabled` map + Security Center UI +
workflow NodeEditor (#7193), the dependency sweep (#7195 — 67 of 74
alerts, deferred #7089/#7090/#7194 tracked), the continuation null-safety
+ risky-test repairs (#7201), the console mobile fixes (#7200/#7202),
Proposal 086 (#7203, docs-only), and the content-graph 1.0.12 upload prep
(#7198 — sub-project flag-not-edited, ZIP built). New scope rules
executed: the `[Unreleased]` pre-staging conversion (#6809 rule); the
in-window sub-project version bump corrected the ADDON_INVENTORY row
in-pass (1.0.11 → 1.0.12); the wporg-submission skill's frontmatter was
found two versions stale (1.1.99) despite its in-window content update.
OI-1 group 62 (new: `@since 1.2.10` ×7 one-behind) + group 60 extension
(+2 `2.4.x`), zero tool-count change, zero catalog diff, seven skill
reconciliations (plugin ×3 + RELEASE-NOTES, spa-rest-contract, spa-ui,
wporg-submission, test-suite, dependabot-loop, schedule-anything-ops,
content-graph-spa, checkout-integration → 1.2.11), and the stale 1.2.9
build-set removal (30 files — 9 + 2 + 19) + the superseded content-graph
v1.0.11 ZIP (2 files — v1.0.12 built in-window))

Preceding windows:
`docs/project/plans/1.2.10-docs-catch-up.md` (latest executed — the
1.2.10 pass over PRs #7178–#7186: the console-migration Phase 5b–5d
continuation (#7180, Proposal 084 — the orphaned cost/analytics
REST-controller registration fix in `includes/bootstrap/loader.php`,
the real Analytics page, the Unified Blueprints catalogue, the
Command-Center-into-Dashboard absorption, plus the semantic DataTable
+ grouped collapsible sidebar console polish), the console crash fixes
(#7184 — the blueprints 500 admin-context class gating, React error
#310 on four pages with the permanent `react-hooks/rules-of-hooks`
ESLint gate, the settings page + chat dock UX), the server
transcript-storage meter (#7185 — `get_storage_bytes()` + the
`storage_bytes` envelope field), the dependency advisory sweep
(#7186 — markdown-it 14.3.3 / MCP SDK 1.32.0 / launch-editor 2.14.2,
14 of 16 alerts), the full tracked-bundle rebuild (#7182, 16 files),
the standalone SPA endpoint sync (#7181), the rebuild-discipline
skills (#7183 — spa-ui + dependabot-loop Step 7), and the Cloudways
Anti-Bot Protection playbook (#7178). New scope rule executed: a
reverted-and-relanded PR pair (#7179 → #7180) counts once — the
reverted PR's tree is a strict subset of the re-land. OI-1 group 60
extension (+13 `@since 2.4.0` in the two Pro REST controllers,
recorded not fixed), zero tool-count change, zero catalog diff, five
in-window skill frontmatter reconciliations (spa-ui, dependabot-loop,
spa-rest-contract, test-suite, schedule-anything-ops → 1.2.10), and
the stale 1.2.8 build-set removal (30 files — 9 + 2 + 19))

Preceding windows:
  `docs/project/plans/1.2.9-docs-catch-up.md` (the
  `docs/project/plans/1.2.4-docs-catch-up.md` (executed — the
  1.2.4 pass over PRs #6998–#7010: the MCP client-quirk hardening
  (#7007, Proposal 066 — the `WP_MCP_AI_Tool_Schema_Auditor`, the
  pre-staged `[Unreleased]` converted, zero tool-count change), the
  nvoos-chart recipes + `create_chart_fence` (+1 base, #7003/#7005
  with the `design-chart-recipes` skill), Model Foundry Phase 1 (+3
  Pro exporters, Proposal 067, #7008 with the
  `mcp-ai-wpoos-model-foundry` skill), the Content Graph explorer
  page in the Pro SPA (#6998 — sub-project flag-not-edited for the
  CG plugin's `visual-config` route + credential auth; the
  `mcp-ai-wpoos-content-graph-spa` skill landed in-window), the
  standalone SPA deploy/auth hardening (#6999/#7000/#7002/#7004/#7006
  + the static-server headers #7009), the F&B toggle fix (#7010),
  the **user-directed partial `@since` reconciliation** (the literal
  `2.x.0` placeholder family — never recorded in OI-1 — corrected to
  `1.1.43`/`1.1.51`/`1.1.54`/`1.2.4`, blame-verified; model-foundry
  `1.6.0` + chart-fence `1.4.0` → `1.2.4`; the mcp-apps 1.9.x family
  + OI-1 groups 1–54 stay parked — the new A2 scope rule),
  skill-count 66 → 69 (three new skills in-window with the README
  repo-map fold-in owed — A5 fired again; the AGENTS.md §1.5
  design-* 34 → 35 correction), tool count +1 base +3 Pro →
  ~354/~1,342/~1,696, zero catalog diff, zero sub-project edits,
  and the stale 1.2.2 build-set removal (6 root files — the 1.2.3
  ZIP set landed in-window))

Preceding windows:
`docs/project/plans/1.2.3-docs-catch-up.md` (executed — the
  1.2.3 pass over PRs #6984–#6996: the CORS same-origin enforcement
  (#6986 — the 12th security class `WP_MCP_AI_CORS_Guard` overriding
  core's origin reflection, the `cors_allowed_origins` setting, zero
  tool-count change), the standalone-SPA WordPress login (#6993,
  Proposal 064 — the fourth auth mode via an Application Password +
  the OOS streaming-CORS fix), the SPA REST auth fixes (#6990 —
  credential-scoped transcripts/approvals + session-nonce re-bind,
  closes #6987/#6985), the schedule-manager multi-recipient
  `notify_email` + quick wins (#6991 — closes #6642/#6651; OI-5 closed,
  OI-4 item 5 fixed), the standalone-SPA cookie mode + `serve.mjs`
  proxy + chunk splitting (#6994), the `.env` loading (#6996), the npm
  ESM-dist fixes + Vite demo (#6984 — alpha.4 publish deferred), the
  CORS/Velocity docs (#6989) + triage snapshot (#6992), the build fixes
  (#6988 `git init -b main`; #6995 deploy-tree layout), **two changelog
  pre-staging anomalies caught-up** (the #6986 CORS block post-hoc
  inserted into the shipped [1.2.2] section — relocated into [1.2.3]
  and recorded as a new scope rule; the #6993 [Unreleased] section —
  converted), one new OI-1 group (54: `@since 1.2.2` ×14 — cors-guard
  ×12 + schedule-manager/plan-tool ×2, one-behind), the security-class
  count 11 → 12 surfaces (copilot-instructions ×2, CLAUDE.md ×2,
  FOR_REVIEWERS ×2 stale-10 corrections, EU_AI_ACT), three skill
  reconciliations (plugin ×3 + RELEASE-NOTES + the CORS entry version
  fix; spa-ui — the fourth auth mode + proxy/env/deploy notes; updates),
  the stale 1.2.1 build-set removal (30 files — 9 + 2 + 19) with the
  ollama-demo.json URL carry, zero tool-count change, zero catalog
  diff, and zero skill-count change (66))

Preceding windows:
  `docs/project/plans/1.2.2-docs-catch-up.md` (executed — the
  1.2.2 pass over PRs #6966–#6982 + the direct `c9d54bd273` CI commit: the
  chat-profile system (#6977, Proposal 015 — server-enforced read-only mode,
  the 11th security class, `GET/POST /mcp-ai/v1/chat-profile` deliberately
  not a tool, zero tool-count change), the F&B assistant packs (#6982,
  Proposal 062 Phase 4 — four importable bundles + the seeder, no new
  slugs), the Google OAuth production readiness (#6981 — `drive.file`
  unification, Calendar Minimal, upstream revocation), the Pro SPA v2 fixes
  (#6974 dead-class default assistant + non-admin visibility; #6976 sidebar
  toggle + live sessions; #6979 TS parity + full JS rebuild), the test drift
  fixes (#6978/#6980 — both lessons skill-encoded), the CI/build fixes
  (#6970 SPA tag-release + new release-spa-addons.yml; #6972 demo-videos
  manual-only), the docs-hub 0.5.3 pre-submission pass (#6966/#6967/#6968 —
  tag pushed + LIVE on the wp.org directory) and content-graph 1.0.10
  (#6973 — excluded-source pruning; run Rebuild Graph once), Proposal 063
  (#6969, docs only), three new OI-1 groups (51: `@since 2.2.0` ×84
  chat-profile wave; 52: `@since 2.1.1` ×1 pro helper; 53: `@since 1.2.0`
  ×1 oauth-manager) + the group-50 extension (#6982's 1.6.0 ×3), the
  OI-4 extension (#6974's pagination-fields fixture accumulation — **closed
  by the 1.2.3 window's #6991**),
  five skill reconciliations (plugin ×3 + RELEASE-NOTES + the stale
  Architecture count line; wporg-submission Fifth pass; checkout-integration
  0.5.3/1.0.10 refs; test-suite 68 → 69 patterns; updates), the
  FOR_REVIEWERS pre-existing drift corrections (Chat SPA 0.7.0, SaaS
  Controller 0.3.0, Comic Reader 0.5.0, MCP Gateway 0.1.1, Schedule
  Anything SPA 0.2.0, Design System rename, Media Studio 0.6.1, Toolkit
  Shell 0.3.0), the security-class count 10 → 11 surfaces
  (copilot-instructions ×2, CLAUDE.md ×2), the stale 1.1.99 build-set
  removal (30 files — 9 + 2 + 19) + the superseded docs-hub
  v0.5.1/v0.5.2 + content-graph v1.0.8 ZIPs (4 files — the tag-pending
  rule's completion), zero tool-count change, zero catalog diff, and zero
  skill-count change (66))

Preceding windows:
  `docs/project/plans/1.2.1-docs-catch-up.md` (executed — the
  1.2.1 pass over PRs #6954–#6964 + the five direct Proposal-061 doc
  commits: the **version-jump decision executed** (1.1.99 → 1.2.1 — the
  ROADMAP's planned 1.2.0 scope was delivered early across v1.1.1–v1.1.35,
  so the first 1.2-line release is numbered 1.2.1; the OI-1 "Blocked on"
  line records the decision), the Food & Beverage Management Pro Toolkit
  (#6962, Proposal 062 — 21 gated `fnb_*` Pro tools, 20/20 Check-totals
  oracle, phases 4/5b/6/8/9/10 deferred in the implementation plan), the
  Docs Hub content tools (#6964 — 5 `docs_hub_*` Pro tools), the MCP
  server identity tool (#6956 — `mcp_server_info` +1 base, `_meta`
  block, bridge-name seam; CG-AI sync = tracker Pending row), the Docs
  Hub checkout upsell (#6963 — addon 0.5.1 → 0.5.2; the v0.5.2 ZIP is
  tag-pending so `nvoos-docs-hub-v0.5.1.zip` stays until the new build
  lands), the skill-catalogue gap fixes (#6954 — notes pre-staged into
  the 1.1.99 section in-window), the Elementor autoload fix (#6961),
  content-graph 1.0.9 + checkout polish (#6959/#6958 — sub-project,
  flag-not-edited), three new coding-time skills in-window (spa-ui,
  toolkit-creation, checkout-integration — 63 → 66 with the count
  bookkeeping landing with the introducing PRs), two in-window skill
  updates (#6960 wporg-submission + test-suite 67 → 68 patterns),
  two new OI-1 groups (49: `@since 1.2.0` ×1 in mcp-server-info.php;
  50: `@since 1.6.0` ×63 across the new food-beverage folder) with
  convention notes (docs-hub 0.5.2 ×39 addon-version correct; CG 1.0.9
  sub-project correct; skill-catalogue 1.11.0 ×6 file family; doc-gen
  2.10.0 ×29 folder's 2.x family), OI-2 figure moved to ~353/~1,339/~1,692,
  OI-8 extended (+27 new slugs) and OI-10 extended (32nd toolkit), the
  stale 1.1.98 build-set removal (30 files — 9 + 2 + 19, no
  ollama-demo.json carry — already at 1.1.99), tool count +1 base
  +26 Pro, and the #6955/#6962/#6963 skill-count surfaces verified
  66 in-window)

Preceding windows:
  `docs/project/plans/v1.1.99-docs-catch-up.md` (the v1.1.99
  pass over PRs #6936 + #6938–#6952: the SPA UI stack enhancement (#6952,
  Proposal 060 — toolkit-shell 0.2.0 → 0.3.0 + schedule-anything-spa →
  0.2.0 with shipped vitest suites; the addon partial-bump rule fired on
  the three toolkit-shell test files still pinning 0.2.0 — fixed in-pass),
  the MCP Gateway OAuth 2.1 resource server (#6945, Phase 1 — RFC 9728
  metadata + challenges, zero-dep JWT, scope site-binding, no passthrough;
  Phases 2–5 deferred; gateway stays 0.1.1 with an Unreleased changelog
  section), the Docs Hub Playground demo + wp.org Live Preview
  (#6944/#6946–#6949), the gateway listing prep + icon + Claude Code
  plugin (#6941–#6943), the Figma skills catalogue (#6938 — the
  agent-skills.md catalogue-section fold-in owed), the Gmail body fixes
  (#6939), the Complete-ZIP blueprint stripping (#6936/#6940 — #6936
  merged 14 s before the #6935 catch-up and joined this window per the
  #6787 rule), the Fleet Operator token masking (#6950), the #6941
  deferral executed in-pass (.env.example `STATUS_EXTERNAL_TARGETS` +
  `.context/media-worker.md` external-targets notes), four skill
  reconciliations (test-suite description 66 → 67, playground-demos
  description + docs-hub demo, plugin ×3 + RELEASE-NOTES v1.1.99 section
  with the bundled-base sync, the gateway addon skill's OAuth section),
  the proposals-README 060 entry, the stale 1.1.97 build-set removal
  (6 root files) + the superseded nvoos-toolkit-shell-v0.2.0.zip (the
  v0.3.0 ZIP lands via the in-flight build-spa-addons run), zero
  tool-count change, and **no new OI-1 group** (the window's `@since
  0.3.0` ×12 are the toolkit-shell addon convention; #6937's post-window
  1.1.98/1.1.0 tags were already reconciled))

Preceding windows:
  `docs/project/plans/v1.1.98-docs-catch-up.md` (the v1.1.98
  pass over PRs #6927–#6934: the Figma-to-Elementor design-to-build pipeline
  (#6934, Proposals 057–059 — docs + the new `design-figma-to-elementor`
  skill, coding-time 62 → 63, base bundled 75 → 76, the README repo-map
  fold-in owed — A5's "the introducing PR may skip the count bookkeeping"
  rule fired again: AGENTS.md/copilot-instructions/agent-skills.md were
  updated in-window but the README row was missed; Phase 3 demo/verify
  deferred on live endpoints), the Unified Blueprints release-build + gating
  fixes (#6933 — root-anchored `examples` exclusions, toolkit-enablement
  gating), the gateway sync dispatch + changelog (#6927), the dependabot
  sweep (#6931 — 138/166 alerts via bounded in-major bumps, 28 deferred in
  #6930, dashboard dismissed same-day), three skill reconciliations (plugin
  ×3 + RELEASE-NOTES with the bundled-base sync of #6932's cross-reference,
  ai-assistant-admin bundled ← Zed — the bundled copy was still the
  pre-v1.1.79 rewrite, updates, dependabot-loop reference), the
  proposals-README 057/058/059 entries, the stale 1.1.96 build-set removal
  (30 files — 9 + 2 + 19) with the ollama-demo.json URL carry, zero
  tool-count change, and **no new OI-1 group** (zero added `@since` tags
  in-window))

Preceding windows:
  `docs/project/plans/v1.1.97-docs-catch-up.md` (the v1.1.97
  pass over PRs #6898–#6914: the ECC-inspired agent-harness enhancements
  (#6912, Proposal 056 — cascade routing on both engines via the lib/core
  `CascadeRouter` + the legacy `WP_MCP_AI_Cascade_Executor` gate with Pro Jev
  classifier wiring, the +2 base tools `run_assistant_eval` + `scan_assistant_security`,
  hook profiles, the session distiller's canonical `wp_mcp_ai_memory_stored`
  event, the +1 Pro `suggest_workflows_from_history` miner — all inert by
  default, CREDITS attribution), the OOS parity-gap closure (#6913 — 428/429
  gate envelopes via `translate_gate_exception()`, `apply_pre_response_render()`
  on all three surfaces, the agentic-iteration bridge, the parity script
  35 → 38 features + the `parity-check` CI job), the gateway protocol
  negotiation (#6914), the 23-package public npm publish wave (#6898/#6904–#6909/#6911
  — the v1.1.96-deferred publish executed), tool counts +2 base +1 Pro →
  ~352/~1,313/~1,665, four skill reconciliations (plugin ×3 + RELEASE-NOTES,
  test-suite 65 → 66 patterns with the parity-check gate, updates, the
  workflow-builder cross-reference), the proposals-README 056 entry, the
  stale 1.1.95 build-set removal (30 files — 9 + 2 + 19) with the
  ollama-demo.json URL carry, and **no new OI-1 group** (all 30 in-window
  `@since` tags correctly pre-tagged 1.1.97). **Post-window:** #6925 (branched off this catch-up and squash-merged — PR #6924 closed as superseded) added the non-force gateway mirror sync + bumped the gateway addon 0.1.0 → 0.1.1; the 0.1.1 pins were reconciled into the current-release surfaces by the `chore/1.1.97-post-gateway-bump-docs` follow-up — when a squash of a catch-up branch lands with an addon bump of its own, sweep the just-written version pins before closing the superseded PR)

Preceding windows:
  `docs/project/plans/v1.1.96-docs-catch-up.md` (the v1.1.96
  pass over PRs #6895–#6897: the `@nvdigitalsolutions/nvoos-mcp-bridge` npx
  package + Fleet Operator editor config generators + the `addons/mcp-gateway/`
  public fleet MCP endpoint (Proposals 054/055, addon 0.1.0 → inventory #31,
  addon count 29 → 30, the npm-publish/mirror/Velocity/directory deferrals
  noted), the per-request memory cut + bootstrap hardening (#6896 — the lazy
  tool registry with third-party-wins slug conflicts, the gated OOS pre-warm,
  the catalog-migration `filemtime` short-circuit, the `autoload=false` Pro
  blob options + one-time repair, the bootstrap-integrity guard + fail-soft
  loader, the updater `VERIFY_FILES` +17, the new Site Health
  `wp_mcp_ai_file_integrity` test, 9 dead FF/Yahoo registry entries removed,
  the `Inline_Async_Tick_Trait` double-declaration fatal fixed — 42 MB vs
  74 MB A/B), the worker runtime-version completion (#6895), a new OI-1 group
  (48: `@since 1.2.0` ×1 in the registry's `wp_mcp_ai_tools_init` docblock),
  three skill reconciliations (plugin ×3 + RELEASE-NOTES with the npx-bridge
  transport pointers, test-suite 64 → 65 patterns, updates), the
  FOR_REVIEWERS addon-count 29 → 30 + Fleet Operator 1.0.0 + MCP Gateway rows,
  the ADDON_INVENTORY Fleet Operator row correction (0.1.0 → 1.0.0) + new
  MCP Gateway row #31, the stale 1.1.94 build-set removal (30 files — 9 + 2
  + 19), and zero tool-count change (no registrations))

Preceding windows:
  `docs/project/plans/v1.1.95-docs-catch-up.md` (the v1.1.95
  pass over PRs #6874–#6893:the nine-toolkit hardening wave (#6875/#6876/
  #6882/#6883/#6885/#6886/#6887/#6889/#6892/#6893 — the per-toolkit audit loop
  under the new `mcp-ai-wpoos-toolkit-audit` skill, 62 skills; email-marketing
  verified clean #6891; confirmed fatals: unguarded `shell_exec()`, the
  nonexistent Gemini `generate_content()` + global `wp_mcp_ai_chat_completion()`,
  array-content `preg_match()`/`trim()` fatals, the media `year_month` traversal
  closed, the never-loadable loose incident tools), the real image processing
  for the four placeholder tools (#6881, issue #6877 — Media Worker 3.3.0 →
  3.4.0, the `/api/image/enhance|upscale|edit` routes + the two new Pro traits),
  the `list_mcp_tools` toolkit labels + Newsletter bootstrap fix (#6874 — the
  pre-staged [Unreleased] CHANGELOG converted), the inter-step SSE keepalives
  (#6879 + the Phase 4b offload proposal), the fixture swaps (#6886/#6890),
  a new OI-1 group (47: `@since 1.9.5` ×1 in the keepalive test — plus
  convention notes for the 1.4.0/2.10.0/2.7.0/2.1.0/1.5.0/1.1.55 additions),
  the OI-9 extension (the #6883 port-wide unguarded-resolver sweep queue),
  two skill reconciliations (test-suite description 63 → 64 patterns, the
  README repo-map 61 → 62 fold-in), the FOR_REVIEWERS addon-count 27 → 29 +
  Media Worker 3.4.0 corrections, the proposals-README SSE entry, the
  ADDON_INVENTORY Media Worker row, the stale 1.1.93 build-set removal
  (30 files — 9 + 2 + 19), and zero tool-count change (no registrations);
  post-window #6895 fixed the worker's three missed runtime version strings
  (the partial-bump miss now codified as an A2 scope rule))

Preceding windows:
  `docs/project/plans/v1.1.94-docs-catch-up.md` (the v1.1.94
  pass over PRs #6865–#6872: the ChatGPT plugin addon + OAuth 2.1
  resource-server contract (#6871 — `addons/chatgpt-plugin/` 0.1.0,
  `WP_MCP_AI_OAuth_Resource_Server` + the two `/.well-known/` endpoints, 401
  `WWW-Authenticate` on the MCP route, per-tool `securitySchemes`,
  `nvoos_get_profile` +1 base, RFC-9728 token acceptance, proposals 053,
  inventory #30), the Decision-Scope Guard (#6866, Proposal 052 — domain +
  authority ceilings, banned domains fail closed, the
  `WPMCPAI.Decisions.ScopeDeclared` severity-5 sniff), the toolkit MCP grant
  runtime enforcement + tool exposure + OOS chat parity (#6872 — the
  pre-staged [Unreleased] CHANGELOG converted), the FlowHub MCP OAuth login
  proxy carry (#6867), the safe-mode REST error masking admin opt-in +
  correlation `ref` (#6869, closes #6860), the Site Health fatal/false-positive
  fixes + Docker hardening (#6870), the markdown-it bounded-floor bump
  (#6868), the test-drift fixes (#6865), a new OI-1 group (46: `@since 1.4.0`
  ×1 in `assistant-cpt.php` — the mcp-servers folder's module tags are the
  convention, group-23 extension: `@since 2026.10` ×6 in the
  decision-scope-guard), the in-window readme.txt/mcp-ai-wpoos.php provider
  header 15 → 18 correction (v1.1.93-pass missed spot), four skill
  reconciliations (plugin ×3 + RELEASE-NOTES, elementor ×2,
  test-suite patterns 61–63, dependabot-loop bounded-floor case, updates),
  the in-window ADDON_INVENTORY #30 entry + header refresh, the proposals
  README 052 move + 053 addition, the stale 1.1.92 build-set removal
  (30 files — 9 + 2 + 19), and the OI-8 extension (`nvoos_get_profile` missing
  from tool-status.txt))

Preceding windows:
  `docs/project/plans/v1.1.93-docs-catch-up.md` (the v1.1.93
  pass over PRs #6849–#6863: the media-worker fleet status monitoring (#6849 —
  worker 3.2.0 → 3.3.0, the opt-in STATUS_ENABLED status module, +2 base tools
  `get_fleet_status`/`get_site_uptime`, `GET /mcp-ai/v1/status/sites`, the Pro
  Status Dashboard fleet section), the WP-CLI
  parity & hardening (#6852, Proposal 050 — dispatcher extraction, `tool
  call`, 11 new commands, `manage_options` gating, `docs/operations/wp-cli.md`),
  the FlowHub MCP Apps surfacing + proxy carry (#6854/#6861), the Financial
  Planner OpenStock parity (#6857, Proposal 051 — Finnhub provider, +3 Pro
  tools incl. the orphaned blueprint registration), the October 2026 Track B
  model-catalog refresh (#6863 — v2026.10.03, 238 models, **18 providers —
  Z.AI joins**, provider-count line 15 → 18 with the FOR_REVIEWERS
  provider-list fix), the Media Studio 0.6.1 `/ai/generate` fix
  (#6853/#6858), the schedule create/save trigger fixes (#6855/#6856), the
  validated-tool `auto` aspect-ratio fix (#6859), the undici 7.30.0 advisory
  (#6850), the preset/manifest repairs (#6851), the in-window dependabot-skill
  edit (#6862), four new OI-1 groups (42: `@since 1.1.90` financial wave ×62;
  43: `@since 1.3.0` Pro CLI ×25; 44: `@since 1.2.0` base CLI + tests ×11; 45:
  `@since 1.1.92` remote-site-manager/mcp-app-registry ×6 one-behind), six
  skill reconciliations (plugin ×3 + RELEASE-NOTES, elementor ×2,
  schedule-manager ×2 + drift repair, analytics-reporting/media-workflow/
  product-research CLI canonicalization ×2 each, test-suite patterns 58–60,
  updates), the in-window tool-reference partial count edit reconciled (+3
  Pro), the ADDON_INVENTORY Media Worker 3.2.0 → 3.3.0 row correction, the
  stale 1.1.91 build-set removal (6 files) + superseded media-studio and
  saas-controller addon ZIPs (5 files), and the OI-8 extension (5 new slugs
  missing from tool-status.txt)),
  `docs/project/plans/v1.1.92-docs-catch-up.md` (the v1.1.92
  pass over PRs #6839–#6847: the Media Studio fashion production suite
  (#6839/#6844 — the squash-merged chain; addon 0.1.0 → 0.6.0, 8 `fashion_*`
  Pro tools self-gated on the Media Studio AI service, the 10th Workflow
  Builder preset category, +8 Pro tool count), the inline vision data URLs +
  payload optimization (#6846, pre-staged [Unreleased] CHANGELOG block
  converted), the provider content/credential fixes (#6845), the Pro coverage
  manifest regeneration (#6847), four new OI-1 groups (38–41), five skill
  reconciliations, the stale 1.1.90 build-set removal (30 files), and the OI-8
  extension),
  `docs/project/plans/v1.1.89-docs-catch-up.md` (the v1.1.89
  pass over PRs #6802 + #6804–#6810: the Google Classroom ECA integration
  (proposal 046, 12 flag-gated Pro tools + base foundation + new webhook
  route), the Design System addon rename + token-driven email module
  (proposal 047/048, 8 addon-provided nds tools, 0.1.0 → 0.3.0), the Upwork
  MCP connection mode (#6804), the vision/remote/EZuite live-site fixes
  (#6805), the MCP legacy-dialect handshake cache (#6802), the CodeQL closure
  + dependency advisory patches (#6807/#6806), the coverage-manifest repair
  (#6808), three skill reconciliations (design-elementor-mcp-connection
  bundled sync + stamps, design-email-marketing bundled sync, design-crm MCP
  mode), the in-window ADDON_INVENTORY version correction (0.2.0 → 0.3.0),
  the stale 1.1.87 build-set removal (30 files), and +12 Pro tool-count)
