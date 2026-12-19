# Release Notes Archive — quick notes v1.1.93 through v1.2.34

Moved out of `SKILL.md` on 2026-12-19 by the v1.2.38 docs catch-up pass
because SKILL.md crossed Zed's ~100 KB skill-load limit (100,052 B).
These are the compact per-version operational quick notes that preceded
the inline v1.2.37 / v1.2.38 entries; full detail for every release
stays in [`../RELEASE-NOTES.md`](../RELEASE-NOTES.md).

**v1.2.34 operational quick notes** (full detail in RELEASE-NOTES.md):
**v2 onboarding is the default first run** — five presets configure assistants,
tools, models, memory, the OKF pack and monthly cost caps;
`WP_MCP_AI_ONBOARDING_V1` restores the legacy wizard and
`WP_MCP_AI_ONBOARDING_V2=false` disables v2. **DND semantics** — the CRM send
gate treats an absent do-not-disturb row as `clear` and only an unreadable
stored record as `unknown`; `manage_crm_dnd` reads, writes and clears it.
**Bootstrap order** — `includes/bootstrap/oos-autoloader.php` now registers
`Nvoos\Core` before `loader.php`, so a Pro CRM support class can no longer
fatal on `CampaignStoreInterface`. **Workspace snapshot** —
`export_workspace_snapshot`/`import_workspace_snapshot` round-trip a redacted
`nvoos-crm-workspace` bundle; import previews by default and needs
`confirm: true` to apply. Tool count ~413 base + ~1,424 Pro (~1,837 — +4 Pro);
addons 34; skills 98.

**v1.2.7 operational quick notes** (full detail in RELEASE-NOTES.md):
**F&B universalisation + open-format ingestion** (PRs #7094–#7096, Proposal
078) — the F&B toolkit goes multi-tenant: `WP_MCP_AI_Fnb_Tenant_Profile`
de-couples currency (neutral keys + legacy `*_lkr` aliases), `render()`
de-venues both assistant surfaces, a universal single-folder ingestor scores
Drive files to table roles, and `fnb_export_report` (+1 Pro) exports CSV/PDF.
**Sinhala TTS** (PR #7099) — `generate_sinhala_speech` (+1 base) routes via
SpeechGen `si-LK` / Hugging Face MMS / custom webhook. **Pro SPA expansion**
(PRs #7078–#7080) — `#/docs` / `#/media` / `#/documents` iframes; headless
credential auth (#7085) + keep-alive tabs (#7075) + surface fix (#7076).
**Schema hardening** (PRs #7087/#7100/#7104) — boolean `required` hoisting +
empty `properties` as `{}`. **Google Workspace** (PRs #7097/#7101/#7105) —
unified credential resolution + native Sheets reads. **F&B reliability** (PRs
#7091/#7092/#7102/#7103); **team-member slug resolution** (#7088).
**Dependency** (PR #7074) — gateway SDK → 1.31.0. **Skills** — coding-time
73 → 74 (`-universalisation`, `-ingestion`); bundled 76 → 77 (+dictation-app).
Tool count +1 base +1 Pro → ~355 base + ~1,377 Pro (~1,731 total); 12
security classes; 18 providers; 30 addons (all unchanged).

**v1.2.6 operational quick notes** (full detail in RELEASE-NOTES.md):
**Google Drive OAuth restored** (PR #7053) — `drive.readonly` restored
alongside `drive.file` behind `wp_mcp_ai_google_drive_oauth_scope` (the
#6981 per-file narrowing broke `search_drive`/`get_drive_file` + the F&B
tools for pre-existing content). **F&B reader reliability** (PRs #7057/#7060/
#7061/#7062) — Sheets-API-v4 multi-worksheet reads, a `DEMO_WORKBOOK_ID`
fallback, the `spreadsheets.readonly` OAuth scope + actionable Sheets-scope
errors, a CSV exporter, and 18 shipped demo tables. **OCR vLLM** (PR #7055)
— the self-hosted client now speaks the vLLM contract (`extra_body.vllm_xargs`),
base + CG Pro mirror byte-identical. **Drive fixes** (PR #7051) — the
inline-async-tick trait double-declare fatal, response-body logging, and
`folder_id` clearing. **Dictation + SPA** (PRs #7041/#7043–#7050/#7063/#7066/
#7072) — a CDP browser agent, FastConformer, the polish gate, the
`spa-surfaces` endpoint + the drawer-401 credential fix — **no plugin registry
surface**. **Dependency** (PR #7059) — `shell-quote` → 1.12.0. Tool count
unchanged: ~354 base + ~1,376 Pro (~1,730 total); 12 security classes; 18
providers; 30 addons (all unchanged).

**v1.2.5 operational quick notes** (full detail in RELEASE-NOTES.md):
**GTmetrix × WPCode performance toolkit** (PR #7026, Proposal 068) — the
`enable_gtmetrix_toolkit` Pro module registers 23 `gtmetrix_*` tools plus
the read-only `list_wpcode_snippets` (a shared
`WP_MCP_AI_Pro_WPCode_Snippet_Repository` extracted from
`create_wpcode_snippet`); `gtmetrix_install_wpcode_fix` is drafts-only +
chat-restricted; `wp mcp-ai pro gtmetrix seed-assistant`. **Food & Beverage
Phase 9** (PR #7032) — five transactional-table CPTs behind
`enable_fnb_native_storage`, the `fnb_import_table` bridge, and nine
`fnb_pr_*` purchase-request tools on the QMS engine; the F&B admin menu
surfaces via the module registry (#7029) and one-click assistant-pack
seeding (#7033). **Dictation companion + SPA** (PRs #7017–#7040) — hardens
`examples/nvoos-dictate` (capture/hotkey/VAD/credential fixes, whisper
speed, macOS port, local LM Studio/Ollama + video, VLM label polish) and
adds env-driven login presets to `examples/nvoos-pro-spa-vite` (#7031) —
**no plugin registry surface**. **Docs & skills** — coding-time skills
71 → 72 (`mcp-ai-artcraft-ops`, `design-performance-audit`); sub-project
content-graph 1.0.11 wp.org prep (#7014). Tool counts +34 Pro → ~354 base
+ ~1,376 Pro (~1,730 total); 12 security classes; 18 providers; 30 addons
(all unchanged).

**v1.2.3 operational quick notes** (full detail in RELEASE-NOTES.md):
**CORS same-origin enforcement** (PR #6986) — WordPress core reflects any
Origin back with credentials on every REST response, so the "Same Origin"
setting was a silent no-op; the 12th security class `WP_MCP_AI_CORS_Guard`
(priority 20) replaces the reflection in `site` mode (exact-allowlisted
origins echoed — site origin + the `cors_allowed_origins` textarea +
the `wp_mcp_ai_cors_allowed_origins` filter; everything else gets the
site origin with credentials off; scope `/mcp-ai/v1` by default — widen
via `wp_mcp_ai_cors_guard_route_prefixes`). **Standalone SPA WordPress
login** (PR #6993, Proposal 064) — a fourth auth mode via an Application
Password (Basic auth over REST; real user + capabilities mounted; the
Basic header attaches only to the configured site origin). **SPA REST
auth fixes** (PR #6990 — closes #6987, #6985) — transcripts/approvals
accept a pure assistant credential (scoped to the issuing assistant;
`approve`/`deny` stay `manage_options`); the session nonce re-binds the
auth cookie before minting. **Quick wins** (PR #6991) — multi-recipient
`notify_email` (comma/space/semicolon lists), the tool-status CRM slugs,
the pagination fixture fix. **Standalone SPA** (PRs #6994/#6996) —
cookie-mode proxy detection + JSON guards, the zero-dependency
`scripts/serve.mjs` production proxy, `React.lazy` chunk splitting, and
`.env` loading. **npm packages** (PR #6984) — three invalid-ESM dists
rebuilt; the alpha.4 publishes deferred (needs npm auth). Counts
unchanged: ~353 base + ~1,339 Pro (~1,692 total); security classes
11 → 12.

**v1.2.2 operational quick notes** (full detail in RELEASE-NOTES.md):
**Chat profiles with server-enforced read-only mode** (PR #6977, Proposal
015) — `write` + `read-only` built-ins resolved server-side per request
(user meta → site default → write fail-safe; a client can never widen its
own grant; guests default to read-only); the 11th security class
`WP_MCP_AI_Read_Only_Profile_Gate` (priority 0, before the
destructive-ops gate); `GET/POST /mcp-ai/v1/chat-profile` deliberately not
a tool (no mid-run self-elevation); `wp mcp-ai chat-profile` WP-CLI;
settings `chat_profile_enabled`/`default_chat_profile`/`guest_chat_profile`.
**F&B assistant packs A1–A4** (PR #6982, Proposal 062 Phase 4) — `wp mcp
ai pro fnb seed-assistants` imports the four bundles through the shared
portability engine. **Google OAuth production readiness** (PR #6981) —
`drive.file` scope unification behind `wp_mcp_ai_google_drive_oauth_scope`,
Calendar Minimal default, upstream revocation on disconnect. **Pro SPA v2
fixes** (PRs #6974/#6976/#6979). **Sub-projects** — docs-hub 0.5.3 (live
on the wp.org directory) and content-graph 1.0.10. Counts unchanged:
~353 base + ~1,339 Pro (~1,692 total).

**v1.2.1 operational quick notes** (full detail in RELEASE-NOTES.md): the
**Food & Beverage Management Pro Toolkit** (PR #6962, Proposal 062) — 21
`fnb_*` tools behind `enable_fnb_toolkit` (default off), 20/20 Check-totals
oracle vs the demo workbook, 5 schedule + 2 workflow presets. **Docs Hub
content tools** (PR #6964) — five `docs_hub_*` tools with traversal-safe
path validation. **MCP server identity** (PR #6956) — `mcp_server_info`
base tool + `list_mcp_tools` `_meta` + the informational
`X-MCP-Bridge-Name` seam. **Docs Hub checkout upsell** (PR #6963, addon
0.5.1 → 0.5.2) — the Content Graph commerce stack in the wp.org plugin
(follow-up: tag `docs-hub-v0.5.2` + SVN upload). **Fixes** — skill-catalogue
sidecars + GitHub token (#6954) and the Elementor partial-deploy warning
flood (#6961). Counts: ~353 base + ~1,339 Pro (~1,692 total; +1 base
+26 Pro).

**v1.1.99 operational quick notes** (full detail in RELEASE-NOTES.md): the
**SPA UI stack enhancement** (PR #6952, Proposal 060) — toolkit-shell
0.2.0 → 0.3.0 (Radix primitives, TanStack TableView, @dnd-kit Kanban,
RHF+zod FormView, sonner, `--nds-*` tokens) and schedule-anything-spa →
0.2.0 (Tailwind v4, shadcn-style kit, @xyflow/react v12); shipped suites
31/31 + 23/23. The **MCP Gateway gains an OAuth 2.1 resource server** (PR
#6945, Phase 1) — RFC 9728 metadata + `WWW-Authenticate` challenges,
zero-dependency JWT validation, scope site-binding, no token passthrough;
inert until `GATEWAY_OAUTH_ISSUER`; Phases 2–5 deferred (gateway stays
0.1.1). The **Docs Hub Playground demo + wp.org Live Preview** ships (PRs
#6944/#6946–#6949 — the self-activate loader fix, the 10-page wiki seed,
the full-page `/docs/` SPA demo). **Gmail body extraction** is fixed (PR
#6939 — fallback chain + `body_source`/`body_empty_reason`). **Fleet
Operator tokens are masked** (PR #6950). **Figma skills join the default
catalogues** (PR #6938). **Complete-ZIP blueprint stripping fixed** (PRs
#6936/#6940). Counts unchanged: ~352 base + ~1,313 Pro (~1,665 total).

**v1.1.98 operational quick notes** (full detail in RELEASE-NOTES.md): the
**Figma-to-Elementor design-to-build pipeline** (PR #6934, Proposals
057–059 — docs + the new `design-figma-to-elementor` skill, no PHP) — the
7-stage pipeline (Scope → Read → Plan → Tokenize → Build → Verify →
Handoff) rides the shipped MCP Apps / OAuth / A2A / per-toolkit MCP server
machinery (Figma MCP read, Elementor MCP write; drafts only, never
publish); Phase 3 (demo + Verify seed) deferred on live endpoints. The
**Unified Blueprints page is fixed** (PR #6933) — root-anchored `examples`
exclusions stop release builds from stripping all 65 blueprint JSONs, and
the page now gates blueprints on toolkit enablement. The **gateway mirror
sync** gains `workflow_dispatch` + a version guard against stale
promotions (PR #6927). The **dependabot sweep** (PR #6931) resolves 138 of
166 open npm alerts across 17 trees (28 deferred in issue #6930; dashboard
dismissed). Counts unchanged: ~352 base + ~1,313 Pro (~1,665 total).

**v1.1.97 operational quick notes** (full detail in RELEASE-NOTES.md): the
**Proposal 056 harness** (PR #6912, all inert by default) — cascade model
routing now governs both engines from one `wp_mcp_ai_cascade_enabled` switch
(cheap tier + judge-verified escalation; the framework-core `CascadeRouter`
feeds the OOS engine via WordPress `CascadeClassifier`/`CascadeValidator`
adapters, `WP_MCP_AI_Cascade_Executor` gates the legacy chat path, and the
Pro Jev classifier wires in via the proposal-045 routing signal); the new
base tools `run_assistant_eval` (trajectory judges + deterministic checks)
and `scan_assistant_security` (OWASP-informed config audit, masked secret
evidence); **hook profiles** (minimal/standard/strict, master switch + kill
list); the **session distiller** emits the canonical `wp_mcp_ai_memory_stored`
event (MemPalace/CCT/Graphify/recall hydrate); the Pro
`suggest_workflows_from_history` tool mines the harness trace store. The
**OOS parity gaps are closed** (PR #6913) — the destructive-ops gate no
longer 500s on the OOS path (canonical 428/429 envelopes via
`translate_gate_exception()`), the Output Guardrail + Citation Verifier run
at the final payload on all three chat surfaces, and
`bin/check-chat-parity.php` (35 → 38 features) has a `parity-check` CI job.
The **MCP Gateway now negotiates protocol versions** (PR #6914,
`2024-11-05` fallback — Zed and other strict clients connect). The **public
npm publish shipped** (PRs #6907/#6908): all 23 `packages/` are live at
0.1.0-alpha.3 (`nvoos-mcp-bridge` `latest` = alpha.3; nvoos-api/nvoos-sse-client
republished at alpha.4 with valid JS). Tool counts: ~352 base + ~1,313 Pro
(~1,665 total).

**v1.1.96 operational quick notes** (full detail in RELEASE-NOTES.md): the
**`@<vendor-scope>/nvoos-mcp-bridge` npx package** is now the canonical
zero-config path for Zed / Claude Desktop / Cursor / Codex (`npx -y
@<vendor-scope>/nvoos-mcp-bridge nvoos-mcp <url>`; `nvoos-mcp-ssh` for
SSH-only sites) — it supersedes the manual `bin/mcp-bridge*.js` spawns below
(the package syncs byte-identical from `bin/` via CI); the Fleet Operator
addon emits copy-paste Zed / VS Code / Claude Desktop config blocks
(`generate_zed_json()`/`generate_claude_json()`); the new **MCP Gateway
addon** (`addons/mcp-gateway/`, 0.1.0) exposes the whole fleet as one public
streamable-HTTP MCP endpoint (API-key auth + rotation, per-key rate limits,
`<site-slug>.<tool>` namespacing, fail-closed config); **plain front-end
requests no longer load the ~350-tool registry** (lazy defaults via
`wp_mcp_ai_is_plugin_runtime_context()`, ~32 MB/request saved — REST/admin/
AJAX/cron/CLI behave as before) and the OOS engine pre-warm is gated off
page views; the **bootstrap-integrity guard** + fail-soft loader make missing
files after a partial update degrade instead of fataling (one-time admin
notice, self-healing prune, Site Health `wp_mcp_ai_file_integrity`); the
media worker's runtime version strings report 3.4.0 again.

**v1.1.95 operational quick notes** (full detail in RELEASE-NOTES.md): the
four placeholder image tools now run real processing through the media worker
sidecar (**worker 3.4.0** — `/api/image/enhance`, `/api/image/upscale`,
`/api/image/edit` with the new Pro `WP_MCP_AI_Sharp_Image_Processing` /
`WP_MCP_AI_Provider_Image_Edit` traits); the nine-toolkit hardening wave
(PRs #6875–#6893 — shell gating behind `WP_MCP_AI_ALLOW_SHELL_TOOLS`,
`flatten_response_content()` at provider response boundaries, canonical
`WP_Error` envelopes, the media `year_month` traversal closed);
`list_mcp_tools` now labels previously-unlabelled Pro tools via the new
`get_tool_toolkit()` resolver + `wp_mcp_ai_tool_toolkit` filter; inter-step
SSE keepalive frames keep long agentic chat streams alive through proxies;
the Newsletter 9.4.6+ test-bootstrap fatal is fixed.

**v1.1.94 operational quick notes** (full detail in RELEASE-NOTES.md): the
ChatGPT plugin addon (`addons/chatgpt-plugin/`) + the base OAuth 2.1
resource-server contract (`/.well-known/oauth-protected-resource`,
`/.well-known/openai-apps-challenge`, 401 `WWW-Authenticate` on the MCP route,
per-tool `securitySchemes`, the `nvoos_get_profile` tool — +1 base); the
decision-scope guard bounds every Jev dispatch (domain + authority ceiling,
banned domains fail closed, `WPMCPAI.Decisions.ScopeDeclared` sniff fails CI on
undeclared dispatches); the toolkit MCP grant gate now actually runs outside
wp-admin and granted servers' tools flow into chat/`tools/list`; the OOS chat
path reaches tool-slug + hook parity (`?verbose_errors=1` for admins on masked
REST errors with a correlation `ref`; `get_site_health` WP 6.9 fatal fixed;
FlowHub MCP OAuth login rides the connection proxy).

**v1.1.93 operational quick notes** (full detail in RELEASE-NOTES.md): the
media worker doubles as the fleet status service (opt-in `STATUS_ENABLED=1`);
the plugin gains `get_fleet_status`/`get_site_uptime` + `GET
/mcp-ai/v1/status/sites` + `/status fleet`; `wp mcp-ai` grows `tool call`,
`security`, `model`, and nine Pro entity trees (all mutating subcommands
`manage_options`-gated, `docs/operations/wp-cli.md`); FlowHub MCP connections
surface in MCP Apps with proxy inheritance; Media Studio 0.6.1 fixes the
`/ai/generate` 500; the October catalog refresh (v2026.10.03) adds Z.AI and
refreshes defaults (`gemini-3.8-flash`, `gemini-3.8-live`, `gpt-realtime-2.1`).
