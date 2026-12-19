# USE_CASES_AND_QUICKSTARTS Rev 4.0 Fact Sheet

**Document revision supported:** 4.0  
**Refresh date:** November 30, 2026  
**Tested against plugin:** `1.2.26`  
**Purpose:** Permanent companion record for `docs/getting-started/USE_CASES_AND_QUICKSTARTS.md`. Future refreshes should update this file first, then update the public guide from these facts.

> Counts below are point-in-time sanity checks. The live tool registry (`WP_MCP_AI_Tool_Registry::get_tools()`) is authoritative for runtime availability because optional plugins, Pro addons, and site configuration can change the exposed tool list.

## 1. Version and release ground truth

| Measure | Value | Source |
|---|---:|---|
| `WP_MCP_AI_VERSION` | `1.2.26` | `includes/bootstrap/constants.php` |
| `WP_MCP_AI_PRO_VERSION` | `1.2.26` | `addons/pro/mcp-ai-wpoos-pro.php` |
| Plugin header `Version:` | `1.2.26` | `mcp-ai-wpoos.php` |
| Latest release date | November 30, 2026 | `CHANGELOG.md` |
| Readme stable tag | `1.2.26` | `readme.txt` |
| Model catalog version | `2026.11.03` | `includes/data/model-catalog.json` |
| Catalog provider keys | 18 | Derived from catalog entries |
| Catalog model entries | 251 total / 222 active | Derived from catalog entries |

Sub-project versions (release-note ground truth, v1.2.26):

| Component | Version |
|---|---:|
| Pro addon | 1.2.26 |
| Astro Bridge | 1.3.0 |
| Forge Bridge | 0.4.0 |
| Docs Hub addon | 0.5.3 |
| `nvoos-content-graph` | 1.0.12 |
| `nvoos-content-graph-ai` | 1.0.4 |
| `nvoos-content-graph-ai-platform` | 2.0.0 |
| `astro-velocity` / `astro-forge` | 0.4.2 / 0.3.0 |

Addons not listed here version independently; read the addon's own changelog rather than inferring from the core release.

## 2. Reconciled tool and template counts

| Measure | Value | Source / methodology |
|---|---:|---|
| Reconciled base tools | ~360 | `CHANGELOG.md` `[1.2.26]`; live registry authoritative |
| Reconciled Pro tools | ~1,402 | `CHANGELOG.md` `[1.2.26]`; live registry authoritative |
| Reconciled total tools | ~1,762 | `CHANGELOG.md` `[1.2.26]`; live registry authoritative |
| Base tool class files | 330 | `find includes/tools -name "class-wp-mcp-ai-tool-*.php"` sanity check |
| Pro tool class files | 1,116 | `find addons/pro -name "class-wp-mcp-ai-tool-*.php"` sanity check |
| Profession knowledge documents | 190 | `find includes/knowledge-base/profession-documents -name "*.txt"` |
| GA SPA-manifested Pro toolkits | 10 | `addons/pro/config/spa-manifests/*.json` |
| Pro toolkit settings pages | 55 | `find addons/pro/includes/admin -name "class-wp-mcp-ai-*-settings-page.php"` |
| Toolkit MCP servers | 33 | v1.1.40 Phase 8 release note (4 new: Pro Scheduler, FlowHub, Shopify Sync, EZuite) |
| Pro addon toolkits | 31 | `docs/project/ADDON_INVENTORY.md` (Pro row) |
| Bundled skills | 74 base + 41 Pro | v1.1.72 release note (not re-counted for 1.2.26) |
| Coding-time agent skills | 95 | `.agents/skills/` directory count |
| Addons in monorepo | 33 | `addons/*/` directory count |
| Database toolkit tools | 13 | `addons/pro/includes/tools/database/TOOLS_LIST.txt` |
| Database schedule presets | 5 schedules + 1 workflow | `class-wp-mcp-ai-database-presets.php` |
| Database refusal codes | 27 (4 retryable) | `addons/pro/lib/database/src/Domain/Service/Database/RefusalCode.php` |

### Count interpretation

- Use `~360 base`, `~1,402 Pro`, and `~1,762 total` in prose (unchanged through 1.2.26; the window has a zero diff in the registry).
- Do not use old values such as `~195`, `~635`, `~830`, `~306`, `~1,279`, `~1,585`, `207`, `127`, `70+`, `175+`, `182`, `193`, or `13 toolkits` in the Rev 4.0 guide.
- File counts are sanity checks only. File counts can be higher than runtime registry counts because some classes are abstract, optional-integration gated, helper-oriented, or available only when Pro/third-party dependencies are active.
- Profession templates should be described as `~190 pre-built profession templates` or `~190 professions across 12 categories`.
- Pro tool counts include the standalone Content Graph ecosystem ports; runtime availability depends on the installed addon package, dependencies, and configured credentials.

## 3. Professional template categories

The Rev 4.0 guide keeps the existing 12-category user-facing grouping with the `~190 professions across 12 categories` heading and methodology note.

| Category | User-facing examples to keep |
|---|---|
| Agriculture & Natural Resources | Agronomist, Environmental Scientist, Forester |
| Art, Media & Entertainment | Graphic Designer, Content Writer, Video Editor |
| Business & Finance | Accountant, Financial Advisor, Marketing Consultant |
| Education | Mathematics Tutor, Science Teacher, Academic Advisor |
| Healthcare & Medicine | Registered Nurse, Physician, Pharmacist |
| Law & Public Safety | Attorney, Paralegal, Mediator |
| Science & Engineering | Software Developer, Data Scientist, Chemical Engineer |
| Service Industry | Chef, Event Planner, Customer Service Representative |
| Technology | Web Developer, IT Support, Systems Administrator |
| Trades & Manual Labor | Electrician, Plumber, Carpenter |
| Transportation | Logistics Coordinator, Transportation Manager |
| Miscellaneous | Project Manager, Technical Writer, Translator |

### Team-size verification (carried over from Rev 2.0)

| Team pattern | Verified member count | Source |
|---|---:|---|
| IGCSE teams | 2–5 members across 6 IGCSE team presets (canonical `igcse_academic_support_team` = 5) | `includes/knowledge-base/teams/education-extended-teams.json`, `includes/knowledge-base/teams/education-training-teams.json` |
| Engineering Team | 4 | `includes/knowledge-base/teams/tech-marketing-teams.json` |
| Pharmaceutical Development Team | 4 | `includes/knowledge-base/teams/tech-marketing-teams.json` |
| Research & Data Science Team | 5 | `includes/knowledge-base/teams/tech-marketing-teams.json` |
| Marketing & Growth Team | 4 | `includes/knowledge-base/teams/tech-marketing-teams.json` |

## 4. GA Pro toolkit inventory

### SPA-manifested GA toolkits (unchanged from Rev 2.0)

| Toolkit | Manifest |
|---|---|
| Analytics | `addons/pro/config/spa-manifests/analytics.json` |
| Calendar & Booking | `addons/pro/config/spa-manifests/calendar-booking.json` |
| CRE Debt | `addons/pro/config/spa-manifests/cre-debt.json` |
| CRM | `addons/pro/config/spa-manifests/crm.json` |
| E-commerce | `addons/pro/config/spa-manifests/ecommerce.json` |
| Financial Planner | `addons/pro/config/spa-manifests/financial-planner.json` |
| Law Firm | `addons/pro/config/spa-manifests/law-firm.json` |
| Multilingual | `addons/pro/config/spa-manifests/multilingual.json` |
| Regulatory Registrations | `addons/pro/config/spa-manifests/regulatory-registration.json` |
| Social Media | `addons/pro/config/spa-manifests/social-media.json` |

### Additional Pro settings-page toolkits / verticals

The settings-page inventory contains 55 files. The Rev 4.0 guide should avoid presenting all 55 as GA SPA toolkits; instead it should say there are 10 GA SPA-manifested toolkits plus additional settings-page modules and verticals (31 toolkits in the Pro addon per `ADDON_INVENTORY.md`) whose runtime availability depends on installed Pro features.

New verticals shipped since Rev 2.0 include: Google Workspace (Calendar/Gmail/Drive), Vision Analysis, Composio Connect, FlowHub / Shopify Sync / EZuite inventory sync, self-hosted OCR, Page Agent, DietPi, and the Content Graph ecosystem ports.

**Database Toolkit (167, shipped 1.2.25)** is a settings-page module with a **console** manifest (`addons/pro/includes/toolkits/manifests/database.json`) — not one of the 10 SPA-manifested toolkits. It registers 13 tools, requires PHP 8.2, and ships five schedule presets plus one workflow. Do not count it toward the SPA-manifest total.

## 5. Roadmap / in-development slots

| Item | Treatment in Rev 3.0 guide | Source |
|---|---|---|
| AI Tool Builder | Keep in `Roadmap & Upcoming Toolkits` with a 🚧 in-development banner | Still "Coming Soon - Phase 2.9" in `addons/pro/includes/admin/class-wp-mcp-ai-ai-tool-builder-settings-page.php` (verified 2026-09-08) |
| Architectural verticals | Mention as reserved / specialised Pro verticals, not counted as GA SPA manifest toolkits | Settings-page inventory |
| Chat Channels | Mention as reserved / specialised Pro vertical, not a main Chat SPA use case | Settings-page inventory |
| DJ Management | Mention as reserved / specialised Pro vertical | Settings-page inventory |
| NV Cloud | Mention as reserved / specialised Pro vertical | Settings-page inventory |
| SaaS Controller | Cross-link only to `docs/operations/deployment/saas-controller.md` | Locked decision carried over |

## 6. Changelog features to reflect in `What's New`

Rev 4.0 should summarize changes from September 2026 through November 2026 (`CHANGELOG.md` entries `1.1.82` through `1.2.26`), themed by capability:

- **Scoped database access (1.2.25)** — 13 Pro `db_*` tools for PostgreSQL, MySQL, MariaDB and SQLite; structured queries by default; `raw_sql` behind its own tier; scope with tables/columns/row filter/tiers/caps; masking; keyset pagination; literal-free audit including refusals; async export with checksum; two-phase writes off by default; 5 schedule presets + 1 workflow; PHP 8.2; kernel in the Pro add-on, adapters in `includes/database/`.
- **Model catalog `2026.11.03`** — 251 models / 18 providers (222 active); cost tables re-derived; deprecated entries marked rather than priced.
- **Tool counts** — ~360 base + ~1,402 Pro (~1,762 total), zero diff in the window.
- **Two PHP floors** — plugin 8.1; `lib/*` and the database toolkit 8.2.
- **Forms ingress (Proposal 171)** — shared gate ladder behind Forge Bridge 0.4.0 and Astro Bridge 1.3.0 (idempotency, 256 KB bounded reads, proxy trust, rate-limit signalling).
- **Forged sites (Proposal 172)** — brand-contract and composition gates on every deploy; ECA Directory as a managed reference site.
- **Ecosystem versions** — `nvoos-content-graph` 1.0.12, `astro-velocity` 0.4.2, `astro-forge` 0.3.0, Content Graph AI platform 2.0.0.
- **Platform hygiene** — depth-1 snapshot mirrors, commit-identity guard, folder READMEs enforced for `lib/*`.

## 7. New or refreshed use cases required in Rev 4.0

Rows below the first were carried from Rev 3.0; the surfaces still exist in 1.2.26 but were not re-verified tool-by-tool in this pass.

| Section | Topic | Notes |
|---|---|---|
| §5.6 / §6.6 | Scoped database analysis | 13 Pro `db_*` tools behind `enable_database_toolkit`; PHP 8.2; connections and scopes in **NV oOS Pro → Database**; tier table; 27 refusal codes; 5 presets; ideabits case study. Verified readiness: the ideabits app was on 1.2.22 with no connections, PHP 8.2.36, `pdo_pgsql` loaded, MariaDB 10.11.20 site DB, and per-client external PostgreSQL — so it is a version-blocked readiness case, not a live deployment. |
| §2.x | Google Workspace automation | Calendar connection (Settings → Integrations + Pro Remote Sites), `list_google_calendars`, `list_google_calendar_events`, `update_google_calendar_event`, `delete_google_calendar_event`, `check_google_calendar_availability`, `quick_add_google_calendar_event`, `create_google_calendar_event`, `sync_google_calendar`; Gmail (`get_gmail_message`, `get_gmail_thread`, `list_gmail_connections`, `modify_gmail_message`) and Drive (`get_drive_file`, `list_drive_connections`) read tools are destructive-ops gated. |
| §3.x | Vision Analysis | `analyze_image_objects` behind the NV oOS → Vision Analysis settings page (`enable_vision_analysis_toolkit`, off by default, SSRF-guarded); `annotate=true` returns a labeled bounding-box attachment. |
| §4.x | Workflow Builder + Pro Schedule Manager | Visual ReactFlow DAG builder (9 preset categories, 10 node types, Kahn's-algorithm execution, template variables); 7 scheduler MCP tools (create/update/delete/list/dry-run/history/plan-from-workflows); links `docs/toolkits/` + workflow docs. |
| §5.x | Deep Research | 9 Pro research tools with per-provider fallback routing, citations; research → Paper Store → WordPress draft pipeline (`create_post_from_research`). |
| §6.0 | Toolkit MCP Servers refresh | 33 servers; OAuth 2.0 MCP auth (PKCE, hierarchical scopes, browser-based login, token management UI); JSON-RPC errors return HTTP 200 (SDK compat); legacy HTTP+SSE transport; toolkit-server core ported to `nvoos-content-graph-pro`. |
| §6.x | Content Graph ecosystem | Four standalone plugins: `nvoos-content-graph` (visual knowledge graph), `-ai` (chat runtime + admin), `-ai-platform` (queues, HITL, workflows, tenant isolation), `-pro`; link `docs/project/ecosystem-port-tracker.md`. |
| §13.x | Pro SPA v2 | `[nvoos_pro_spa]` shortcode: chat-first embedded mode, threads, drawers, tool shortcuts, OKF drawer, guest mode. |
| §13 | Chat SPA refresh | v0.7.0, Phase 8 (message actions toolbar, native JSON/chart/video/image rendering, code-block copy buttons). |
| §14 | Docs Hub refresh | v0.4.3 (wp.org pass: no inline scripts, External Services readme section, plugin-check CI); 0.4.2 link-fixer engine. |

## 8. Cost model ground truth

All cost rows in Rev 4.0 cite `includes/data/model-catalog.json` version `2026.11.03`. Prices are catalog seed values and may be overridden from Settings → Models, filters, or provider billing changes.

| Provider | Total / active model count |
|---|---:|
| Anthropic | 16 / 15 |
| Azure | 1 / 1 |
| Baseten | 4 / 4 |
| Cloudflare Workers AI | 22 / 21 |
| DeepSeek | 2 / 2 |
| DigitalOcean Serverless Inference | 5 / 5 |
| Embedded MLC | 3 / 3 |
| Gemini (Google) | 18 / 12 |
| Hugging Face | 11 / 9 |
| Kimi / Moonshot | 5 / 2 |
| LM Studio | 20 / 20 |
| NVIDIA | 57 / 57 |
| Ollama | 33 / 29 |
| OpenAI | 32 / 20 |
| OpenRouter | 9 / 9 |
| TypeSafe (Jev) | 4 / 4 |
| WebLLM | 5 / 5 |
| Z.ai | 4 / 4 |
| **Total** | **251 / 222** |

Computed from `includes/data/model-catalog.json` on 2026-11-30 (`version` `2026.11.03`, 18 providers). TypeSafe Jev is a decision-only provider (`typesafe_decide`) and is never a chat provider.

Required treatment: OpenAI `gpt-6-*` and `gpt-5.4`–`5.6` families, with the `gpt-5` / `gpt-5.1` / `gpt-4.1*` / `gpt-4o*` rows marked deprecated and `gpt-4.1-nano` removed; Anthropic Haiku 4.5 / Sonnet 4.6 / Opus 4.6–5 / Fable 5.1 / Mythos 5; DeepSeek `deepseek-v4-pro` only (`v4-flash` removed); Gemini active set (`2.5-flash-lite`, `3.5-flash-lite`, `3-flash-preview`, `3.6`/`3.8-flash`, `3.1`/`3.8-live`, `4-argon`, `3.1-pro`) with the 2.5-flash/pro, 3.1-flash-lite, 3.5-flash and 3.7-flash rows marked deprecated; DigitalOcean zero-price caveat; Kimi `kimi-k3` + `kimi-k3.1-pro` only (k2* and moonshot-v1* removed); Cloudflare actual LLM rows only; local providers as API-price `$0`; image generation limited to `gpt-image-2`, `gpt-image-2.5-sunburst`, `gpt-image-2.5-flare`, `gemini-3.1-flash-image-preview` and `gemini-nano-banana-2.1`.

Prices re-derived from the catalog on 2026-11-30. Material changes vs Rev 3.0: `deepseek-v4-pro` 0.00066/0.00198 (was 0.000435/0.00087); `gpt-6-luna` is the new floor at 0.0001/0.0005; Cloudflare `llama-4-scout` output 0.00085; most `gpt-5`/`gpt-4.x` rows are now deprecated; `kimi-k2*`, `moonshot-v1*`, `deepseek-v4-flash` and `gpt-4.1-nano` were removed from the catalog.

## 9. Compliance and security edits

- Keep the no-percentage-claims stance.
- Posture links for Rev 4.0: `docs/operations/security/SECURITY_POSTURE.md`, `docs/operations/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_19.md`, `docs/operations/compliance/` directory.
- Data-access controls (database toolkit): least privilege (the role cannot write), minimisation (masking, row filter, caps), auditability (one literal-free record per call including refusals). Link the 167 proposal and `addons/pro/includes/tools/database/README.md`.
- Keep the Unix Theory P0–P6 callout in Custom Tool Development; add the newer guarantees: tools can declare non-loggable result fields (`WP_MCP_AI_Tool_Sensitive_Result_Interface`), credential-bearing URL query params are redacted from logs, destructive-ops gate, fixed-window REST rate limiter with Command Center Lift.

## 10. Link audit notes

Use current repo paths (verified 2026-11-30):

- `docs/features/toolkit-mcp-servers.md` ✓
- `docs/features/memory/transcript-mining.md` ✓
- `docs/features/ai-providers/digitalocean.md` ✓
- `docs/developer/architecture/inline-async-tick-pattern.md` (was `docs/architecture/...`)
- `docs/operations/deployment/saas-controller.md` (was `docs/SAAS_SETUP_GUIDE.md`)
- `docs/operations/security/SECURITY_POSTURE.md`
- `docs/operations/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_19.md` (was `docs/WORDPRESS_ORG_COMPLIANCE_FINAL_STATUS.md`)
- `docs/project/ecosystem-port-tracker.md`
- `docs/features/integrations/composio-connect.md` ✓
- `docs/toolkits/vision-analysis-toolkit.md` ✓
- `docs/developer/architecture/integrations/google-calendar-connection.md` ✓
- `docs/project/proposals/167-database-toolkit-scoped-access-proposal.md` ✓
- `docs/project/proposals/167-database-toolkit-scoped-access-implementation-plan.md` ✓
- `docs/project/proposals/173-use-cases-database-toolkit-doc-enhancement-proposal.md` ✓
- `addons/pro/includes/tools/database/README.md` ✓
- `addons/pro/includes/tools/database/TOOL_INDEX.md` ✓
- `includes/database/README.md` ✓
- `docs/toolkits/database-toolkit-client-onboarding.md` ✓

Removed files — do not link: `docs/ADR_002_toolkit_mcp_servers.md`, `docs/mcp-servers.md`, `docs/ORCHESTRATION_REFERENCE.md`, `docs/HIPAA_POSTURE.md`, `docs/03-wp-org-compliance.md`.

## 11. Troubleshooting entries required

- Keep `Background job stuck at queued, Progress: 0/1` with the updated link (`docs/developer/architecture/inline-async-tick-pattern.md`).
- Add `REST requests blocked by rate limiting` — blocked users appear in Command Center → Restrictions with a Lift button (fixed-window accounting; guest IP-keyed blocks expire on their own).
- Add `Chat SPA / Pro SPA "Cookie check failed" 403s` — the `/mcp-ai/v1/session/nonce` endpoint self-heals stale nonces under full-page caching or session-token rotation.
- Add `Database toolkit reports no tools, or "unavailable"` — version ≥ 1.2.25, PHP 8.2, toggle on, at least one connection; `enable_oos_engine` is irrelevant.
- Add `A database call is refused` — typed codes; scope codes mean fix the grant, not the prompt; only four codes are retryable.
- Add `db_extension_missing on the first database call` — the host lacks the PDO driver; the toolkit refuses instead of fataling.

## 12. Refresh procedure for future revisions

1. Check recent work first: `git --no-pager log -n 20 --oneline --decorate`.
2. Confirm versions in `includes/bootstrap/constants.php`, `mcp-ai-wpoos.php`, `addons/pro/mcp-ai-wpoos-pro.php`, `readme.txt`, and `CHANGELOG.md`.
3. Recompute sanity counts for base tool classes, Pro tool classes, profession documents, SPA manifests, settings pages, toolkit MCP servers, and `.agents/skills/`.
4. Parse `includes/data/model-catalog.json` for `version`, provider keys, active model counts, and seeded prices.
5. Search the target guide for stale values: `~195`, `~635`, `~830`, `~306`, `~1,279`, `~1,585`, `2026.05.04`, `2026.09.05`, `1.1.19`, `1.1.72`, `1.1.81`, `v0.6.0`, `v0.3.9`, `207`, `127`, `70+`, `182`, `193`, `175+`, `13 Pro Toolkits`, `1.3.0`, and fabricated compliance percentages. Intentional exceptions: the `2026.09.05` references in `What's New` and `Cost Considerations`, and the 3.x/2.0 rows in Document History.
6. Recompute the database-toolkit measures: tool count (`TOOLS_LIST.txt`), presets (`class-wp-mcp-ai-database-presets.php`), refusal codes (`RefusalCode.php`).
7. Update the public guide only after this fact sheet has been refreshed.
8. Run Markdown link checks if available and review changed headings against the generated TOC.
