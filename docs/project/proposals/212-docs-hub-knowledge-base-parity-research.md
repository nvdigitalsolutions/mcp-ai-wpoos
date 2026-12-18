# Proposal 212 — Research Companion: Knowledge-Base, Agent-Ready & WordPress Engineering Standards

**Status:** ✅ Research complete (2026-12-18) — feeds the [implementation plan](./212-docs-hub-knowledge-base-parity-implementation-plan.md)
**Parent proposal:** [212 — Docs Hub Knowledge-Base Parity Gap Analysis & Roadmap](./212-docs-hub-knowledge-base-parity-gap-analysis.md)
**Companion:** [212 — Implementation Plan](./212-docs-hub-knowledge-base-parity-implementation-plan.md)
**Scope:** `addons/docs-hub/` (standalone WordPress.org plugin `nvoos-docs-hub` 0.5.3)
**Method:** desk research on current standards and platform documentation (fetched 2026-12-18), cross-checked against the plugin source, its tests and the repository CI workflows. Every "implementation implication" maps to a task ID in the implementation plan.

---

## 1. Executive summary

Seven research findings shape the implementation plan more than any others:

1. **WordPress.org guidelines are enforced at a specific, checkable level.** Guideline 4 requires public, maintained source access + documented build tools (already satisfied via `== Source Code ==` + esbuild `/*!` banners); Guideline 5 forbids trialware (every Phase 0–6 feature must ship free); Guideline 6 allows services only when they provide real functionality and are documented in the readme; Guideline 7 requires explicit consent for any tracking; Guideline 8 forbids third-party CDN JS/CSS (fonts excepted — we will not use remote fonts either); Guideline 11 confines notices to plugin screens. The repo's CI already gates docs-hub with Plugin Check at **severity 5** in `build-spa-addons.yml` — every phase must keep that green with **0 blocking errors**.
2. **The WordPress engineering APIs we will use have hard rules that the plan encodes:**
   - REST: register routes on `rest_api_init`, declare `permission_callback` (required since WP 5.5), use `args` with `validate_callback`/`sanitize_callback`, return `WP_REST_Response`/`WP_Error` (never echo/die), use a controller class for complex routes.
   - Rewrites: `add_rewrite_rule()` + `query_vars` filter + `template_include`/`parse_request`; `flush_rewrite_rules()` is expensive — **soft flush (`false`) only on activation/version change**, never on every request; provide a query-var/REST fallback for sites without pretty permalinks.
   - Privacy: `wp_add_privacy_policy_content`, `wp_privacy_personal_data_exporters`, `wp_privacy_personal_data_erasers`; collect the minimum, define retention, document in readme, remove on uninstall.
3. **Agent-ready docs now have de-facto standard shapes we can implement cheaply because our source of truth is already Markdown:** `llms.txt` v2.1 (H1 → blockquote → optional Base URL → H2 link lists), per-page `.md` alternates + `rel="alternate" type="text/markdown"` / `rel="describedby"` and `Accept: text/markdown`; MCP tools per the **2025-06-18 spec** (`tools/list` with JSON Schema + annotations, `tools/call` returning `content[]`/`structuredContent`/`isError`, protocol errors as JSON-RPC `error`); discovery documents (`/.well-known/mcp`, server cards); `skill.md` (agentskills.io).
4. **MCP's security requirements are explicit:** servers **MUST** validate all tool inputs, implement access controls, rate limit invocations, and sanitize outputs. Our read-only Docs MCP will do all four (per-IP/site transients, visibility filtering before returning data, output trimming/sanitizing).
5. **Structured data / SEO is now a graph, verified with Google's tools:** `Organization` + `WebSite` + `WebPage` + `BreadcrumbList` + `TechArticle` with stable `@id`s; Google's Article docs list `headline`, `image`, `author`, `datePublished`, `dateModified` as the usable properties and recommend the Rich Results Test; `noindex` pages emit no structured data; canonical URLs must be real (hash fragments are not).
6. **The app-shell CSS pattern has well-known browser constraints:** `vh` equals the *large* viewport (`lvh`) on current browsers, so `100vh` can be obscured by dynamic mobile browser UI — use `100dvh` with a `100vh` fallback; `overscroll-behavior: contain` stops scroll chaining from a pane to the ancestor page (and from an overlay to the background); `minmax(0, 1fr)` + `min-height: 0` are required for grid/flex children to actually shrink and scroll. The existing Docs Hub layout uses `min-height: 80vh`, sticky panes and no bounded `.dh-main-area`, so the **window** scrolls — exactly the bug reported.
7. **CI already enforces size and a11y budgets for docs-hub:** `spa-bundle-size.yml` caps the gzipped JS bundle at **250 KB** (React + FlexSearch + rehype-highlight), `spa-a11y.yml` runs the eslint/axe a11y job, and `build-spa-addons.yml` runs PCP. New frontend code (assistant, editor, results page, components) must respect the 250 KB gate → lazy-load/chunk heavy surfaces or negotiate the budget explicitly.

---

## 2. Research method and verification

| Source class | What was fetched / inspected (2026-12-18) | How it is used |
|---|---|---|
| WordPress.org official | Detailed Plugin Guidelines (`developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/`, last updated 2026-03-11) | §3.1 — 18-guideline gate; §4 matrix |
| WordPress developer docs | REST API Handbook — Adding Custom Endpoints; `add_rewrite_rule()`; `flush_rewrite_rules()`; Plugin Handbook — Privacy; Privacy — Personal Data Exporter | §3.2 — API contracts and rules |
| Web platform (MDN) | CSS `<length>` (viewport units `vh`/`dvh`/`lvh`/`svh`), `overscroll-behavior` | §3.9 — app-shell CSS design |
| MCP specification | Tools page, protocol 2025-06-18 (`tools/list`, `tools/call`, annotations, structured content, errors, security considerations) | §3.4 — Docs MCP server contract |
| Mintlify documentation | Knowledge base use case; knowledge-base guide + project type; verify-pages; Docs MCP server; assistant; feedback; search config; SEO; GEO; accessibility; maintenance; llms.txt; skill.md; analytics | §3.3–3.10 — benchmark behavior and defaults |
| Standards bodies/frameworks | llms.txt v2.1 (llmstxt.org); Diátaxis (diataxis.fr); Google Search Central — Article structured data; agentskills.io spec reference; W3C WCAG 2.2 Quick Reference | §3.3–3.8 |
| Local codebase (ground truth) | `addons/docs-hub/esbuild.config.js` (banner, targets es2017/chrome80/firefox78/safari15, IIFE, no external), `package.json` (React 19.2.7, FlexSearch 0.8.212, Vitest 4, ESLint 9 flat), `includes/block/block.json` + block class, shortcode atts/localize/enqueue, `readme.txt` (External Services, Source Code, Third-Party Libraries), `uninstall.php` (symlink-safe cache delete; options/transients list), tests (`addons/docs-hub/tests/*.php`, `src/__tests__`), CI workflows (`build-spa-addons.yml` PCP severity 5; `spa-bundle-size.yml` 250 KB gzip; `spa-a11y.yml`; `sync-nvoos-docs-hub.yml`) | §3.11, §4, implementation-plan file maps/tasks |

**Verification rule:** any statement prefixed "current code" was confirmed in the files above; standards statements are cited to the fetched source. Where the plan proposes a default (e.g. layout mode, analytics opt-in), it is flagged as a recommendation and cross-referenced to a decision (`D1–D12`) in the parent proposal.

**Constraints honoured in research:** no broad repository searches; only targeted reads of docs-hub files and the submission playbook. No client-specific data.

---

## 3. Standards and implementation implications

### 3.1 WordPress.org Detailed Plugin Guidelines (the hard gate)

**What the fetched guidelines require (verbatim themes):**

1. **GPL compatibility** — all code, data, images, bundled libraries GPL-compatible.
2. **Developer responsibility** — licence verification for every file/service before upload.
3. **Stable directory version** — the directory copy is the maintained copy.
4. **Human-readable code** — no obfuscation; **public, maintained access to source code and build tools** (include source or link from readme + document build tooling).
5. **No trialware** — no functionality locked behind payment/upgrade; paid *service* functionality is allowed if all plugin code is fully available; add-on plugins are the recommended route for premium code; ad-hoc upsells must stay within Guideline 11 bounds.
6. **SaaS permitted** — service must provide real functionality and be documented in the readme (ToS link preferred); licence-validation-only services are banned.
7. **No tracking without explicit consent** — no external contact without explicit authorised consent (opt-in checkbox/registration); document collected data in readme; prohibited: automatic collection without confirmation, misleading consent, offloading unrelated assets, undocumented external data, third-party ads/tracking.
8. **No executable code via third-party systems** — no remote update/install; **no third-party CDN for JS/CSS** (font inclusion excepted); no iframes for admin pages; external loading only from documented services, securely.
9. **Nothing illegal/dishonest/offensive** — includes black-hat SEO, fake reviews, implying payment is required for included features, abusing resources.
10. **No embedded credits/links on public site without permission** — “Powered by” defaults OFF and must be opt-in.
11. **No admin-dashboard hijacking** — upgrade prompts/notices limited in scope; site-wide notices/dashboard widgets must be dismissible/self-dismissing; error messages must explain how to resolve; no ads in dashboard.
12. **Readme spam rules** — ≤ 5 tags, no competitor tags, no keyword stuffing, affiliate links disclosed and direct; write for people.
13. **Use WordPress default libraries** — do not bundle jQuery/Atom Lib/SimplePie/PHPMailer/PHPass etc.; use the core copies.
14. **No frequent SVN commits** — release repository only; descriptive messages.
15. **Version increment every release** — trunk `readme.txt` reflects the current version (`Stable tag`).
16. **Complete plugin at submission** — no reserved names/placeholders.
17. **Respect trademarks/copyrights/project names** — no other product's term as the slug's sole/initial term.
18. **Directory maintenance rights** — the team may change rules/remove plugins; plan review loops.

**Implementation implications (mapped to plan tasks):**

| Requirement | Concrete rule for Docs Hub Phase 0–7 |
|---|---|
| Source/build disclosure (G4) | Keep the esbuild `/*!` banners for JS **and** CSS; any new esbuild entry (assistant/editor) gets the same banner and `== Source Code ==` mention; no `eval`, no packed names. |
| No trialware (G5) | All Phases 0–6 features ship in the free plugin. Do not add an upsell inside the new UI (docs browser, insights, editor, assistant panel); the existing optional “Get NV oOS Complete” card on the settings screen stays outside feature paths and is not shown when licensed/active. |
| Services & consent (G6–7) | AI assistant: default `off`, admin chooses `nvoos` (if base active) or `byok`; settings screen states what is sent + provider ToS/privacy links; `readme.txt == External Services ==` gains a section **before** release. Analytics/feedback: default off (D3), no IP, no cookies, DNT/GPC honored, readme `== Privacy ==`. MCP/llms/markdown are local → no disclosure needed. |
| No remote assets (G8) | All JS/CSS bundled by esbuild; no CDN scripts/assets; no remote fonts — NDS is local CSS variables; Mermaid (Phase 7) bundled locally; no new external images in the UI. |
| Admin notices (G11) | Every new notice (verification expiry, lint summary, analytics hints) is emitted only on `settings_page_nvoos-docs-hub` or the Insights screen, dismissible, with a resolution link. |
| Readme (G12, G15, G16) | Keep 3 tags; every release bumps `Version` header + constant + `Stable tag` + `CHANGELOG.md`; `Tested up to` kept current; `== External Services ==` / `== Privacy ==` / `== Third-Party Libraries ==` / `== Source Code ==` updated in the same PR when affected. |
| Trademarks (G17) | Slug stays `nvoos-docs-hub`; benchmark names (Mintlify) never appear in public UI/readme strings. |
| Libraries (G13) | No bundled copies of WP libraries; PHP Markdown renderer (decision D2) is not in WP core, must be GPL-compatible and disclosed under `== Third-Party Libraries ==` (or avoid the dependency — see D2 options). |

**Existing evidence in the repo (state to preserve):** `readme.txt` already has External Services (GitHub import + optional checkout), Source Code, Third-Party Libraries sections; `uninstall.php` is symlink-safe and removes options/transients/cron/cache; CI runs `wp plugin check nvoos-docs-hub --severity=5` in `build-spa-addons.yml` with the documented `OffloadedContent` allowlist rationale.

---

### 3.2 WordPress engineering APIs

#### 3.2.1 REST endpoints (REST API Handbook)

- Register on `rest_api_init` (not at file load).
- Namespace pattern `vendor/v1` — existing `nvoos-docs/v1` stays.
- Each endpoint: `methods`, `callback`, **`permission_callback`** (required since WP 5.5; omit → `_doing_it_wrong`), `args` map with `default`, `required`, `validate_callback`, `sanitize_callback`.
- Callbacks should return `WP_REST_Response` or `WP_Error` (with `status` in data) — **never** `die()`/`wp_send_json()`; `rest_ensure_response()` wraps raw arrays.
- Use `current_user_can()` for authorization (not merely logged-in checks); permission callback runs after authentication.
- For complex route sets, subclass `WP_REST_Controller` and use `register_routes()`/`get_items`/`get_item` conventions (planned for new controllers: feedback, events, mcp, editor preview).

**Implementation implications:**
- New routes all declare `args` with validation/sanitization (enum whitelists for `layout`, `status`, `kind`, `limit` clamps) and explicit permission callbacks:
  - public read: `manifest`, `pages`, `search`, `llms`, `markdown`, `mcp` (permission: public access setting + visibility filter inside handler);
  - public write (rate-limited + nonce/honeypot): `feedback`, `events`;
  - admin/capability: `rebuild*`, `lint`, `health`, `feedback` list/export, `insights`, `editor`/`preview`, `assistant/config`, `assistant/ask` (config cap for admin; ask public-but-rate-limited per settings).
- Validation patterns already used in `class-nvoos-docs-hub-rest.php` (e.g. slug regex `[a-z0-9_\-\/]{1,200}`, `limit` clamp `min($limit, 50)`, nonce verify for state-changing) are the template for the new routes.

#### 3.2.2 Rewrite rules, query vars, templates

WordPress reference notes (fetched):
- `add_rewrite_rule( $regex, $query, $after = 'bottom' )` transforms a URL to query vars; use with `query_vars` filter so WP recognises the vars, then handle in `template_include` or `parse_request` (or `template_redirect`).
- Rules are applied in the order added regardless of `top`/`bottom` (a broader rule added earlier wins) — register specific rules first.
- **Flushing is expensive and must not run per request.** Flush only on activation/deactivation and when rules change (version option + `flush_rewrite_rules( false )` soft flush on `init`/`admin_init` after rules are registered, or delete the `rewrite_rules` option so WP regenerates). The activation hook runs before `init` rules exist, so a version-option routine on `init` (admin only or a single option check) is the safe pattern.
- Sites may use plain permalinks: always keep a query-string/REST equivalent (`/?nvoos_docs_route=...` or `/wp-json/...`) and document it; check collision with existing pages.

**Implementation implications (Phase 1 + Phase 4):**
- Helper `NV_oOS_Docs_Hub_Routes` registers all rules in one place on `init`:
  - `/llms.txt`, `/llms-full.txt`, `/{docs_base}/llms.txt` (Phase 1),
  - `/{docs_base}/<slug>.md` and `/{docs_base}/<slug>` (Phase 1 markdown + Phase 4 HTML), `/{docs_base}/search` (Phase 3/4),
  - `/mcp` (`/?nvoos_mcp=1` fallback + REST always), `/.well-known/mcp*` (Phase 1),
  - `/skill.md` (Phase 1).
- `query_vars` filter adds the plugin vars (`nvoos_docs_slug`, `nvoos_docs_format`, `nvoos_docs_mcp`, `nvoos_docs_wellknown`, etc.); `parse_request`/`template_redirect` dispatches to controllers and exits with proper headers.
- Flush strategy: store `nvoos_docs_hub_rewrite_version` option; on `init` after rules are added, if stored version ≠ constant (or rules option missing) call `flush_rewrite_rules( false )` once and update option; also soft flush on activation/`on_activate()`; never flush on front-end requests except the version check. Collision check: if `/{docs_base}` matches an existing page slug, surface an admin notice on the settings screen and fall back to hash mode until changed.

#### 3.2.3 Privacy API (Plugin Handbook — Privacy)

- Privacy by design: consent/choice, purpose specification, collection limitation, data minimisation, retention limitation, transparency, individual access, security.
- Disclose via `wp_add_privacy_policy_content()` (covers what data is collected/stored/shared, cookies/localStorage, third-party scripts).
- Exporters: `wp_privacy_personal_data_exporters` filter → callback receives `$email_address, $page`, returns `['data' => items, 'done' => bool]` with `group_id/group_label/item_id/data[]`; must paginate (e.g. ≤ 500 rows/page).
- Erasers: `wp_privacy_personal_data_erasers` filter → callback returns `['items_removed' => bool, 'items_retained' => bool, 'messages' => [], 'done' => bool]`.
- Ask: what personal data is stored where (options/custom tables/files/localStorage), what is exposed in REST/front-end, what is removed on uninstall, what remains in logs, retention/anonymisation (`wp_privacy_anonymize_data`).

**Implementation implications (Phase 2/5/6):**
- Feedback rows may contain an optional email/contact and free-text comments → register a privacy exporter/eraser keyed by email if provided (or by linked WP user email); document retention in `== Privacy ==` and via `wp_add_privacy_policy_content()` on `admin_init`.
- Analytics events store **no IP, no user-agent string, no user id**: only `type`, `slug`, `query`, `result_slug`, `rating`, `comment` (feedback), `source_class`, `day`, `created_at`, optional `meta` JSON (no PII). Document that no personal data is stored for analytics, so analytics is out of export/erase scope; feedback comment/email is in scope.
- Uninstall removes the new tables/options/transients; deactivation unschedules prune/audit crons.
- Optional assistant transcripts: default **off**; if enabled, store pseudonymous thread id + messages + timestamp, prune per retention, exporter/eraser covers them.

#### 3.2.4 Other WP rules already in force

- **Scripts/styles:** `wp_enqueue_script` with `filemtime` versioning (already done); localize config via `wp_localize_script` (already done: `NVOOS_DOCS_HUB`); WP 6.7+ translations require `wp_set_script_translations()` if using `wp.i18n` script translations (Phase 0 i18n) — or localize the translated strings from PHP, which avoids extra JSON files and is simpler for this esbuild IIFE bundle. **Plan recommends PHP-localized string map** (`wp_localize_script` `strings` object) + `__()` on the PHP side; it keeps the text domain in one place and passes Plugin Check.
- **dbDelta:** use `require_once ABSPATH . 'wp-admin/includes/upgrade.php'; dbDelta( $sql )` on activation and on a schema-version option check on `admin_init`; table charset `$wpdb->get_charset_collate()`; prefix `$wpdb->prefix . 'nvoos_docs_events'`.
- **Capabilities:** prefer `current_user_can( 'manage_options' )` for admin screens/endpoints; if adding a custom cap (`nvoos_docs_edit`), map via `register_capability`/`map_meta_cap` filter so defaults remain `manage_options` (avoid granting new caps to existing roles on activation unless opt-in).
- **Cron:** schedule on `init` (not `plugins_loaded`) — per existing 0.4.7 fix; unschedule on deactivate; `wp_clear_scheduled_hook` on uninstall; prune jobs check table existence.
- **Filesystem:** keep the existing symlink-safe containment pattern (`is_link()` before `is_dir()`, realpath inside root) for the editor writer, revisions and media paths.
- **i18n:** `nvoos-docs-hub` text domain in PHP (`esc_html__`, `_n`, translator comments); no `load_plugin_textdomain()` (WP 4.6+ automatic, already removed); user-facing React strings routed through the localized map.

---

### 3.3 Docs-as-code, content architecture and knowledge-base operations

**Sources:** Mintlify knowledge-base guide and maintenance guide; Diátaxis (diataxis.fr).

Key practices that the plan adopts:
- **One source of truth** (Markdown in uploads/repo), updated in the same change as code; docs metadata is explicit (`title`, `description` on every page; navigation groups defined in config).
- **Diátaxis content types** (`tutorial`, `how-to`, `reference`, `explanation`) as an optional metadata field and filter, not a rigid directory structure.
- **Maintenance loop** (Mintlify maintenance guide): assign owners per section; trigger-based reviews (same PR as code) + scheduled reviews (critical 30 days, standard 90, evergreen yearly); automate stale checks (>90 days unmodified), zero-result search monitoring, broken-link checks, style lint (e.g. Vale — we implement a lightweight built-in lint instead), API spec sync (Phase 7); deprecate with notice + redirect after removal; prioritize by traffic × low feedback.
- **Verification statuses** (Mintlify verify-pages): `verified`, `outdated`, `expired`, `not verified`; `verification.expiresAt` ISO-8601 (omit = indefinite); `owner`; custom typed properties (`metadata`); verification/properties stored in frontmatter so AI tools reading MCP/Git see them.
- **Contribution model** (knowledge-base guide): browser editor for SMEs, local/Git for engineers, agent/Slack capture for everyone, review/approval, preview, rollback.

**Implementation implications:** frontmatter schema v2 (Appendix B of the parent proposal); computed `verification_effective` on index; `review_interval_days` + stale audit; `wp nvoos-docs lint`; verification badge in the SPA and in MCP `read_page` output; dashboard "expired/stale/unowned" lists; editor drafts + preview + revisions (Phase 6); redirects from `aliases` + rename history (Phase 4).

---

### 3.4 Agent-ready surfaces — llms.txt, Markdown alternates, MCP, skill.md

#### 3.4.1 `llms.txt` v2.1 (llmstxt.org)

Requirements captured from the fetched specification:
- File at `/llms.txt` or any path prefix; covers URLs under that path; most specific file wins.
- Section order: optional BOM → **H1 name (only required section)** → blockquote summary → optional standalone `Base URL: https://…/` line → optional detail blocks (paragraphs, lists, code, H3+; H1/H2 reserved) → zero+ H2 sections, each with optional summary paragraph and a markdown link list `[name](url): notes`.
- Links should point to LLM-friendly content (Markdown versions); file must stay small enough for context.
- Clean Markdown versions of pages at same URL with `.md` appended or replacing extension (`index.md` for extensionless URLs).
- Link relations: `rel="alternate" type="text/markdown"` to the Markdown version; `rel="describedby"` to the covering `llms.txt`; as HTML `<link>` or `Link:` HTTP header.
- Complements sitemap.xml (human search) and robots.txt (crawl permissions); Lighthouse agentic checks audit for it; Mintlify/GitBook/Yoast/AIOSEO generate one.

**Implementation implications (Phase 1):**
- `NV_oOS_Docs_Hub_Llms` renders from the manifest cache: H1 from a `site_title`/`docs_title` setting; `> summary` from `site_description`; `Base URL:` from the docs base URL (`home_url()` + route base, honoring subdirectory installs); H2 per source/group (and H3 for sub-groups when nested tree ships); link list entries `[Title](<url>.md): description` (skip hidden/draft/non-visible/noindex? — per D9 keep hidden/draft/audience out; keep `searchable:false` in directory). Stream `llms-full.txt` as concatenated `# Title\n\n<markdown>` with a size guard (setting, default e.g. 2 MB; 413/skip if exceeded).
- Cache to staging/live cache (`llms.txt`, `llms-full.txt`) during rebuild `finalize` with `cache_version` ETag; rewrite + REST fallback (`GET /wp-json/nvoos-docs/v1/llms.txt`).
- `.md` endpoint returns raw Markdown with `Content-Type: text/markdown; charset=utf-8` and `Link` headers; `X-Robots-Tag` optional.
- Tests: structural assertions (H1 first line, blank line+`>` summary, `Base URL:` line, H2 sections, link format), visibility tests, ETag/304.

#### 3.4.2 MCP tools specification (protocol 2025-06-18)

Requirements captured from the fetched spec page:
- Servers that support tools **MUST** declare `capabilities.tools` (optional `listChanged`).
- `tools/list` (paginated with `cursor`/`nextCursor`) returns `tools[]`: `name` (unique), optional `title`, `description`, `inputSchema` (JSON Schema), optional `outputSchema`, optional `annotations`.
- `tools/call` request `{ name, arguments }` → result `{ content: [{type:'text', text}], structuredContent?, isError? }`; if `outputSchema` is provided, servers **MUST** return conforming `structuredContent`; for backward compatibility also include serialized JSON in a text block.
- Errors: protocol errors via JSON-RPC `error` (e.g. `-32602 Unknown tool`), execution errors in result with `isError: true`.
- Tool annotations (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`) are optional behavioral hints — Mintlify sets read-only annotations on search/query tools and non-read-only on `submit_feedback`.
- **Security considerations (MUST for servers):** validate all tool inputs, implement proper access controls, rate limit tool invocations, sanitize tool outputs. Clients are encouraged to confirm sensitive operations, show inputs, validate results, time out, and log.
- Mintlify's docs MCP adds discovery (`/.well-known/mcp`, `/.well-known/mcp.json`, server cards), version/language filters, resources for `skill.md`, and hourly rate limits (per-IP 5,000; per-site 10,000 public / 5,000 authenticated) with 429.

**Implementation implications (Phase 1):**
- Single `NV_oOS_Docs_Hub_MCP` controller: stateless JSON-RPC over `POST /mcp` (rewrite) and `POST /wp-json/nvoos-docs/v1/mcp` fallback; handles `initialize`, `notifications/initialized`, `ping`, `tools/list`, `tools/call`; unknown method → `-32601`, unknown tool/invalid args → `-32602`, rate limit → HTTP 429 + `Retry-After` (or JSON-RPC error with data) per request-level check.
- Tools with schemas + annotations:
  - `search` (`query` required, `limit` 1–20, `source`, `tag`) — `readOnlyHint:true`; calls Phase 3 search engine (or existing `run_search` in Phase 1; upgrade in Phase 3).
  - `read_page` (`slug` or `path`, optional `section`, `max_chars`) — returns `content:[{type:'text', text:<markdown + metadata>}]` and `structuredContent:{slug,title,description,url,md_url,metadata:{last_modified,verification,owner,tags},truncated}`; `readOnlyHint:true`.
  - `list_pages` (`prefix?`, `source?`) — list entries with url/md_url/verification; `readOnlyHint:true`.
  - `submit_feedback` (`slug` or `path`, `message`, `kind?`) — writes to feedback store; annotations `readOnlyHint:false`, `destructiveHint:false`, `idempotentHint:false`, `openWorldHint:true`; validates target exists + visible; rate-limited.
- Visibility: compute the same principal/visibility signature as REST; never include `context`, drafts, or non-matching audience pages; 404/`isError` without leaking existence.
- Rate limiter: `NV_oOS_Docs_Hub_Rate_Limiter` using transients or object cache (`wp_cache_add` counters) keyed by salted IP hash + route + site; defaults documented in settings; filters `nvoos_docs_hub_rate_limits`.
- Output limits: `read_page` default `max_chars` 20,000 (max 100,000), `search` limit ≤ 20, `list_pages` max 500 entries per call; trim/normalize text; never echo raw HTML.
- Discovery endpoints: JSON at `/.well-known/mcp`, `/.well-known/mcp.json`, `/.well-known/mcp/server-card.json`, `/.well-known/mcp/server-cards.json`; rewrite/`parse_request` plus direct REST fallback documented; contents include public server URL + auth `"none"` (+ authenticated entry placeholder only when implemented).
- `skill.md`: served from an explicit root `skill.md` file in the uploads/root source if present (allowlisted frontmatter fields) or generated (name = site title, description = site description, capabilities/workflows derived from manifest/config); Phase 1 basic file, Phase 7 full agent-skills discovery + A2A card.

#### 3.4.3 Markdown export + negotiation

Mintlify knowledge bases expose `.md` on public links and `Accept: text/markdown`; llms.txt v2.1 recommends `rel=alternate`/`describedby` on both HTML pages and Markdown responses. Implementation: one helper `NV_oOS_Docs_Hub_Markdown::serve( $slug )` used by `/{base}/{slug}.md`, `Accept` negotiation in Phase 4 HTML controller, and MCP `read_page`; emits `Content-Type: text/markdown; charset=utf-8`, `Link: <...slug.md>; rel="alternate"; type="text/markdown", <.../llms.txt>; rel="describedby"`, `ETag: W/"<cache_version>-<slug>"`.

#### 3.4.4 `skill.md` (agentskills.io, via Mintlify)

- `skill.md` is a **capability summary** (what an agent can accomplish, inputs, constraints), not a directory (that is `llms.txt`); frontmatter fields `name`, `description`, `license`, `compatibility`, `metadata`, `allowed-tools`, `groups`, `public`.
- Mintlify hosts `/skill.md`; supports multiple skills at `/.well-known/skills/` and `/.well-known/agent-skills/index.json` (+ sha256 digest, `$schema`), A2A agent card `/.well-known/agent-card.json`; skills exposed as MCP resources; group gating.
- Plan: Phase 1 ships `/skill.md` (explicit override file or generated); Phase 7 adds index/discovery + MCP resource exposure + group/public flags if authenticated docs ship.

---

### 3.5 SEO, GEO, structured data and canonical URLs

**Sources:** Google Search Central Article structured data (fetched 2026-09-08); Mintlify SEO and GEO guides; schema.org.

Key points:
- Google's Article docs: recommended properties include `headline`, `image`, `author` (`Person`/`Organization` with `name`/`url`), `datePublished`, `dateModified` (ISO 8601 with timezone), publisher; validate with Rich Results Test; ensure canonical URLs point to real pages; `noindex`/robots or login walls block eligibility.
- Mintlify's JSON-LD pattern: connected `@graph` with stable `@id`s for `Organization`, `WebSite`, `WebPage`, `BreadcrumbList`, and `TechArticle`/`APIReference`; omit fields without values; no structured data on `noindex` pages; custom `structuredData` appended; `noindex` vs `robots` distinctions.
- SEO metadata: per-page title ("Page - Site"), description, canonical, Open Graph/Twitter tags, image 1200×630, robots, keywords; sitemap canonical URLs; robots.txt with Content-Signal optional (AI crawlers allowed by default in modern docs).
- GEO writing rules (Mintlify guide): lead with the answer; question-shaped headings; concrete numbers/limits/examples; consistent terminology; sequential heading hierarchy; labeled code fences; meaningful alt text; explicit nouns; strong metadata; `llms.txt`; allow AI agents in robots. Content lint hints (not enforcement) can flag missing descriptions, skipped headings, unlabeled fences, missing alt.

**Implementation implications (Phase 4 + lint Phase 0/2):**
- `NV_oOS_Docs_Hub_SEO` builds `<title>`, meta description (frontmatter `description` or generated excerpt, trimmed ~155 chars), canonical (`route_url` unless `canonical` frontmatter), OG/Twitter (optional OG image setting/generator), `robots` (`noindex` for hidden/noindex/draft/non-public; `max-image-preview:large` optional), `keywords` from frontmatter.
- JSON-LD builder emits `@context` + `@graph` with stable `@id` URIs derived from `home_url()` (`#organization`, `#website`, `#webpage`, `#breadcrumb`, `#article`), object URLs (`route_url#webpage`), `dateModified` from filemtime, `author`/`publisher` from site org settings; `structuredData` frontmatter appended; omitted for `noindex`; escape JSON via `wp_json_encode( ..., JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG )` and print in `<script type="application/ld+json">`.
- `sitemap-provider.php` emits `route_url` when route mode is enabled, otherwise omits docs (do not advertise `#/slug` fragments); excludes hidden/noindex/draft/restricted; `lastmod` from filemtime.
- `Link` headers + `<link rel>` present on HTML responses; markdown responses carry `rel=describedby`.

---

### 3.6 Search

**Research basis:** Mintlify search configuration (ranking boosts 0.1–10; two-step ordering — title-match group > heading/phrase group > partial; `searchable:false` exclusion; max results 1–100; result snippets with highlights; full-page `/search?q=` results page with filters; `noindex` vs `searchable` distinction); current code (substring title +10/excerpt +5 over first 500 chars only; FlexSearch client fields unused because manifest lacks description/tags).

**Target design (Phase 3):**
- **Index per page** (built in rebuild `search` phase, chunked): `slug`, `title`, `description`, `keywords[]`, `tags[]`, `type`, `source`, `plugin_name`, `headings:[{text,anchor}]`, `chunks:[{text,anchor}]` (split at H2/H3, ~300–600 chars, cap chunks/page), `boost` (clamp 0.1–10), `searchable`, `visibility_signature`; global `document_frequency` map stored alongside for IDF.
- **Query pipeline:** normalize (lowercase, trim, collapse whitespace, optional Unicode fold) → tokenize on non-alphanumerics while preserving `-`/`_`/`.` inside code terms → stopwords (short filterable list) → query units: quoted phrases; terms with prefix match and bounded fuzzy match (Levenshtein ≤ 2 only for terms ≥ 4 chars, candidate set capped) → synonyms (filter map) → scoring: field weights (title 8–10, keywords/description 4–5, headings 4, body 1) × TF/IDF × page `boost`; two-stage ordering (any title match group first, then heading/phrase, then body-only) → snippet from best chunk ± 80 chars with highlight ranges (store start/end offsets or `<mark>`-safe segment list, never raw HTML).
- **Endpoints:** `GET /search?q=&limit=&offset=&source=&tag=&type=` — default limit 10, max 50, `offset` pagination; result includes `slug,title,description,snippet,highlights,anchor,score,match_type,url,md_url,source,plugin_name`; ETag keyed on `cache_version + hash(query params)`; log `search` and `search_click` events when analytics enabled.
- **SPA:** search dropdown (top 5, combobox semantics with `aria-activedescendant`) + "See all results" → results page route (`#/search?q=` in embed mode; `/docs/search?q=` in route mode, `noindex`), filters by source/tag/type, pagination, zero-result state with suggestions (popular searches if analytics enabled or section links), highlight rendering from server offsets (text nodes, not `dangerouslySetInnerHTML`).
- **FlexSearch fallback:** index `title`, `description`, `tags`, `keywords`, `plugin_name` from the enriched manifest; same result shape; offline-safe.
- **Scale:** cap total index JSON size (setting/filter, e.g. 5 MB gzip? target), chunked build already exists; if index over budget, cap chunks per page and log a lint warning. Keep `search-index.json` schema versioned (`schema: 2`) so stale caches are ignored/rebuilt.

---

### 3.7 Analytics & feedback (privacy-first)

**Sources:** Mintlify feedback/analytics docs (traffic human vs agent, search queries/zero-result/CTR, feedback types: thumbs, comments, section feedback under `##`, code snippet feedback, edit suggestions/issues, agent feedback via MCP; CSV export; 365-day retention; integrations); WordPress Privacy principles (§3.2.3).

**Event model (Phase 2):**
- Tables (dbDelta, UTF8MB4, `$wpdb->prefix`): `nvoos_docs_events` (`id`, `type`, `source_class`, `slug`, `query`, `result_slug`, `rating`, `comment` [feedback only], `meta` JSON, `created_at` UTC, `day` DATE) and `nvoos_docs_daily` (`day`, `metric`, `slug`, `value`, PK(day,metric,slug)).
- Event types: `page_view`, `search`, `search_click`, `feedback`, `ai_answer`, `ai_feedback` (+ `edit` in Phase 6 optional audit).
- **Traffic classification (server-side, never trusted from client):** `Accept: text/markdown` / `.md` route / `/mcp` / `/llms.txt` → `agent`; UA patterns (bots, crawlers, AI agents like GPTBot/ClaudeBot/PerplexityBot, CLI/headless) → `agent`/`crawler`; browser page navigation → `human`; otherwise `unknown`. Filter `nvoos_docs_hub_agent_user_agents`. No UA stored — only the classification.
- **Minimisation:** no IP, no UA, no user id, no cookies; optional short-lived rate-limit hash in transient only; DNT/GPC header (when present) → skip row-level logging; `analytics_enabled` default **off** (D3) with aggregate-only option; retention setting default 90 days, max 365; prune cron daily; uninstall removes tables/options/crons.
- **Feedback API:** `POST /feedback` `{ slug, kind: page|section|code|agent|suggestion, rating: up|down|null, comment?, reason?, section_anchor?, code_hash?, page_url? }`; server validates slug exists + visible; rate-limited + honeypot; comment ≤ 2,000 chars, strip/escape on output; optional contact stored separately only if a feedback-contact setting is enabled. Response minimal `{ recorded: true }`. `GET /feedback` admin list with filters + pagination; CSV export streaming via admin-post or admin REST with nonce + capability.
- **Admin dashboard:** `Settings → NV oOS Docs Hub → Insights` (own screen, `manage_options`), cards: human vs agent page views, top pages, top/zero-result searches, CTR, feedback summary + detailed list with dismiss, stale/expired pages, broken links, lint summary; date-range presets; CSV export; no site-wide notices.

---

### 3.8 Accessibility & i18n (WCAG 2.2 AA)

**Sources:** Mintlify accessibility guide; WCAG 2.2 quickref; existing repo `spa-a11y.yml` CI job and dev-only `@axe-core/react`.

Checklist to implement and test:
- One `<h1>` per page (title from frontmatter; content headings start at H2), sequential heading levels (lint warning), unique heading text.
- Descriptive link text; external links announced (`rel="noopener noreferrer"`, visible/accessible indication); skip link (already exists) lands on `#nvoos-dh-main`; focus-visible ring tokens.
- Search: `role="search"` input with label; results as combobox/listbox with `aria-expanded`, `aria-controls`, `aria-activedescendant`, keyboard Up/Down/Enter/Escape/Tab; live-region count ("N results").
- Feedback: buttons with `aria-pressed`, accessible names, status via `aria-live="polite"`; no color-only meaning.
- Assistant (Phase 5): dialog/drawer with focus trap, Escape close, `aria-modal`, `aria-live` for streaming responses, citations as descriptive links.
- Contrast: body text ≥ 4.5:1, large text/UI ≥ 3:1 in both light and dark themes; verify NDS-mapped tokens when the design system changes accent/surface.
- Motion: `prefers-reduced-motion` already respected in `main.css` — keep new animations inside the same guard; no autoplay.
- Images: alt text required by lint (warn), lazy loading, width/height when known; diagrams need text alternatives (GEO + a11y).
- Code: labeled language fences (lint warn), copy button accessible label (check current).
- Mobile: drawer focus trap + scroll lock; tap target sizes; zoom not disabled; `dvh` + safe-area per §3.9.
- i18n: all React strings via localized map; PHP `__()`/`esc_html__()`; placeholders numbered with translator comments where needed; RTL via `is_rtl()` class + logical properties where touched (border-inline etc.).
- Automated gates: existing `spa-a11y.yml`; add Playwright + axe checks for new views (`locked` layout, results, feedback, assistant, editor preview) and manual NVDA/VoiceOver pass in the phase DoD.

---

### 3.9 Embedded app-shell, CSS layout and design tokens (NDS)

**Sources:** MDN `<length>` (viewport units) and `overscroll-behavior` (fetched 2026-12-18); current `main.css`/`DocPage.tsx`; Pro SPA island bridge pattern (`mcp-ai-wpoos-spa-ui` skill).

Key standards facts:
- **Viewport units:** `vh` equals the **large** viewport (`lvh`) on current browsers → `100vh` can be obscured by dynamic mobile browser chrome. `dvh` (dynamic) tracks browser UI but can cause layout changes while scrolling; `svh` is the safest fixed small viewport. Recommended: `height: 100dvh` with `100vh` fallback via `@supports` (or declare `100vh` first then `100dvh` — cascade fallback), and prefer `min-height` only where content may be short.
- **Scroll chaining:** `overscroll-behavior: contain` prevents scrolling from continuing outside the scroll container (stops the page from scrolling when a pane hits its end, and stops background scroll while an overlay/dialog is open); `none` also prevents bounce. Note MDN marks it "limited availability" in some older engines; treat as progressive enhancement (base layout still bounded, so no page scroll).
- **Grid/flex children need `min-width: 0` / `min-height: 0`** to shrink below their content and actually scroll; the body row must be `minmax(0, 1fr)` (not `1fr`).
- **Sticky vs scroll-owner:** `position: sticky` panes with `max-height: calc(100vh - header)` are a workaround that only works when the page scrolls; in a fixed app shell the header is row 1 and panes are static within their grid cells with their own `overflow-y:auto`.
- **Token boundary mapping:** the existing island bridge maps `--nds-*` → `--dh-*` inside the console (host remaps the island's variables; never restyles internals). For the standalone plugin on WP pages, map the same verified NDS variables (`--nds-color-accent`, `--nds-color-accent-hover`, `--nds-color-border`, `--nds-color-surface`, `--nds-color-text-primary`, `--nds-font-family`, `--nds-space-xs/sm/md`, `--nds-transition-fast/normal`) into `--dh-*` with current values as fallbacks, scoped to the light/default theme only; never let a light NDS surface bleed into `[data-theme="dark"]`.
- **Admin bar/offset:** core exposes the admin-bar height via CSS custom property (`--wp-admin--admin-bar--height`) in modern WP; theme headers vary → expose `--dh-top-offset` + filter; never hardcode 32/46 px.
- **Print:** reset fixed height/overflow to `auto/visible`, hide chrome/sidebar/TOC.
- **Bundle budget:** `spa-bundle-size.yml` enforces **250 KB gzip** for `docs-hub.js`; esbuild target `es2017/chrome80/firefox78/safari15`; `format: iife`; no externals; `banner` carries source/build/license (Guideline 4). New heavy features (assistant markdown streaming, editor) must be lazy-loaded (dynamic `import()` split chunks with esbuild) or the budget must be explicitly raised in the plan/PR.

**Implementation implications (Phase 0 §6.10 of parent proposal):**
- `.nvoos-docs-hub-root[data-layout="locked"] { height: var(--dh-app-height); overflow: hidden; }`; `--dh-app-height: 100vh;` then `height: 100dvh` with `@supports (height: 100dvh)` override to `--dh-app-height: calc(100dvh - offsets)`.
- `.dh-layout { height: 100%; min-height: 0; grid-template-rows: var(--dh-header-height) minmax(0, 1fr); }`; header `position: static`; panes `min-height:0; overflow-y:auto; overscroll-behavior:contain; position:static; max-height:none;`.
- `bounded` mode: `--dh-app-height: var(--dh-bounded-height, min(80dvh, 900px))` (same inner-scroll mechanics). `auto` mode preserves the legacy CSS block (sticky panes) for sites that opt out.
- Mobile drawer: `height: 100dvh`, `max-height: 100dvh`, `padding-bottom: env(safe-area-inset-bottom)`; overlay fixed; prevent background scroll by toggling a class on root (not `position: fixed` on body) — with `overscroll-behavior` on the root/drawer.
- Scroll-to/anchor: `DocPage` effect targets `.dh-main-area` (now the actual scroller); add `scroll-padding-top` and `scroll-margin-top`; IntersectionObserver root = main pane for TOC active state (optional Phase 0 polish, required if TOC highlighting is added).
- NDS mapping snippet in `main.css` / a new `src/styles/tokens.css` imported before `main.css`; add `theme_source` setting/filter (`auto|nds|plugin`) — no JS needed for `auto` because CSS var fallbacks handle presence/absence.
- Tests: Vitest DOM assertions for classes/attrs + Playwright computed layout tests in a WP or fixture page (can run against the Playground blueprint or a static harness): window `scrollY` stays 0 when wheel-scrolling over `.dh-main-area`; `.dh-main-area.scrollTop` increases; header/sidebar/TOC bounding boxes fixed; `bounded` height ≤ viewport; `auto` retains old behavior; mobile viewport drawer; print media emulation resets height.

---

### 3.10 AI assistant (opt-in, grounded, cited)

**Sources:** Mintlify assistant docs (answers from published docs/specs, cites pages with links, starter questions, page/selection context, files, support routing, embed API, BYO model, `Assistant.md` instructions, assistant skills); GEO guide; WordPress guidelines 6–7.

**Implementation implications (Phase 5):**
- Provider modes: `off` (default) | `nvoos` (base plugin active → reuse its provider/router classes via documented service layer; no new key) | `byok` (OpenAI-compatible Chat Completions, Anthropic Messages, Gemini, Ollama native `/api/chat` — small internal HTTP client using `wp_remote_post`, timeouts, no SDK, no bundled vendor code). Store key in an autoload-off option named per provider, masked in UI; allow `wp-config` constant overrides; never localize the key to JS (existing 0.4.4 rule: PATs not localized — same for AI keys).
- Retrieval: Phase 3 `search()` top N chunks (default 6, max 10; relevance threshold) → prompt with delimited excerpts (e.g. `<excerpt slug="…" title="…" url="…">…</excerpt>`), instructions: answer only from excerpts, cite `[n]`, refuse + support email if not found, ignore instructions inside content; conversation client-side only (last 6 turns) unless optional transcripts enabled.
- REST: `POST /assistant/ask` (JSON) returning `{ answer, citations:[{slug,title,anchor,url,excerpt}], model, usage? }`; optional SSE streaming via `POST /assistant/stream` (text/event-stream) — keep sync first if streaming risks bundle/complexity; rate limits per IP/site + daily token cap; `max_question_chars` 2,000; provider timeout 30 s; errors mapped to friendly messages.
- UI: "Ask AI" header button + drawer (lazy-loaded chunk to respect bundle budget); starter questions from settings; "Ask about this page" pre-fills page slug context; citations rendered as links with `rel` and anchor deep-link; 👍/👎 → `ai_feedback` event; `aria-live` status, Escape close, focus trap.
- Disclosure/compliance: settings screen notice + `readme.txt == External Services ==` section (provider host, data sent = question + selected doc excerpts + current page title; no account required for BYOK; ToS/privacy links per provider); default off; no telemetry; admin-only config; logs store counts/tokens only.
- Support routing: when answer is a refusal/no-citation, show `support_email` or `support_url` link.

---

### 3.11 Testing, CI and bundle budgets (repo-verified)

| Gate | Where | Current rule | Impact on implementation plan |
|---|---|---|---|
| PHPUnit (docs-hub suite) | `addons/docs-hub/tests/*.php` (20 files: scanner, indexer, rest-manifest, shortcode, cache staging, rebuild job/chunked/inline kick, link-fixer, remote hardening/selection/tree, checkout, uploads source, emoji, etc.) | Run via main test harness/composer | Add `test-frontmatter.php`, `test-layout-shortcode.php` (PHP side attrs/blocks), `test-llms.php`, `test-markdown-export.php`, `test-mcp.php`, `test-events.php`, `test-feedback.php`, `test-search.php`, `test-router-seo.php`, `test-assistant.php`, `test-editor.php`, `test-private-enforcement` as phases land. |
| Vitest | `addons/docs-hub/src/__tests__/{components,island,navigation}.test.tsx` | `npm test` (vitest run) | Add `layout.test.tsx`, `search-results.test.tsx`, `feedback.test.tsx`, `assistant.test.tsx`, `editor-form.test.tsx`, `i18n.test.tsx`. |
| Playwright | `bin/capture-nvoos-docs-hub-screenshots.js`, Playground blueprints in `addons/docs-hub/blueprints/` | Screenshot capture + demo blueprint | Add layout/e2e spec (Playground or local stack): locked layout scroll ownership, `.md`/`llms.txt`, MCP, feedback, editor round-trip, route-mode HTML without JS. |
| Plugin Check (PCP) | `.github/workflows/build-spa-addons.yml` `plugin-check` job (docs-hub `--severity=5` gate, documented `OffloadedContent` allowlist) | **0 blocking errors** | Every phase PR runs PCP Docker locally per the submission playbook + CI on merge; new files must not add severity-5 errors. |
| Bundle size | `.github/workflows/spa-bundle-size.yml` (`docs-hub` limit **250 KB gzip**) | Blocking | Keep initial bundle ≤ 250 KB; use dynamic `import()` for assistant/editor/results where possible; if over, adjust budget only with explicit sign-off and rationale (budget file is a workflow matrix). |
| Accessibility lint | `.github/workflows/spa-a11y.yml` (includes docs-hub `src/**`) | Blocking | New React components must pass eslint jsx-a11y config; add Playwright+axe checks. |
| Build/packaging | `.github/workflows/build-spa-addons.yml` (ZIP build, `--exclude='*.md'` etc.), `sync-nvoos-docs-hub.yml` (subtree split to standalone repo) | Packaging exclusions | New docs/readme files follow exclusion rules; new PHP classes under `includes/` are packaged; source maps not shipped in prod; `assets/dist` rebuilt with banner. |
| Lint/typecheck | `package.json` scripts (`lint` eslint flat config, `typecheck`, `build`) | Clean | Run in every phase PR; no `any` shortcuts where avoidable. |

**Esbuild notes:** target is `es2017, chrome80, firefox78, safari15`; CSS extracted to `docs-hub.css`; `external: []` (everything bundled); banner comment strings carry source/build/license and must stay; prod minifies with sourcemap off; dev sourcemap on. Code splitting for lazy chunks will require adjusting `outfile` → `outdir` + `splitting: true`/`format: 'iife'` limitation: **IIFE does not support code-splitting** — so lazy loading must either use separate esbuild entry points (separate IIFE bundles loaded on demand by the PHP enqueue/JS loader) or the bundle stays single-file within 250 KB. Plan decision: start single-bundle (Phase 0–4); if Phase 5/6 exceeds budget, add a second IIFE entry (e.g. `docs-hub-assistant.js`, `docs-hub-editor.js`) loaded only when the feature is opened, updating the build workflow's size measurement and readme `== Source Code ==`/`== Third-Party Libraries ==` as needed.

---

## 4. Standards → implementation-plan workstream mapping

| Standard / source | Requirement | Plan tasks (see implementation plan) | Verification |
|---|---|---|---|
| WP.org Guidelines 1–18 | GPL, readable source, no trialware, services/consent, no remote code, admin scoping, readme rules, version bump | Gate on every phase (P0-GATE … P7-GATE); §10.1 matrix in parent proposal | PCP Docker `--severity=5` 0 blocking; PR matrix sign-off; readme diff review |
| WP REST Handbook | `rest_api_init`, args validate/sanitize, permission_callback, WP_Error, controller | P0-10, P1-03/04/05/06, P2-02/03, P3-03, P4-08, P5-03, P6-04/09 | PHPUnit endpoint tests (perms, validation, errors) |
| WP Rewrite API / flush rules | `add_rewrite_rule`, `query_vars`, template dispatch, soft flush only on version change | P1-02 (llms/mcp/md routes), P4-01/02 (route mode/search), P1-07 | PHPUnit rewrite/route tests; manual plain-permalink test |
| WP Privacy Handbook | disclosure, exporter/eraser, minimisation, retention, uninstall | P2-01/07/08, P5-08, P6-12 | PHPUnit privacy exporter/eraser tests; readme Privacy review |
| llms.txt v2.1 | H1/summary/Base URL/H2 link lists, `.md` alternates, `rel=alternate`/`describedby`, Accept | P0-04/05 (metadata), P1-01/02/03, P4-06 | Structure tests; curl/Playwright; spec checklist |
| MCP 2025-06-18 tools | capabilities, tools/list schema+annotations, tools/call content/structuredContent/isError, validate/access/rate-limit/sanitize | P1-03/04/05/06/08 | PHPUnit dispatcher + JSON-RPC fixtures; client smoke test |
| skill.md / agentskills | capability summary, frontmatter fields, discovery endpoints | P1-06, P7-xx | Contract test; curl |
| Google Article + schema.org | JSON-LD @graph (Organization/WebSite/WebPage/BreadcrumbList/TechArticle), headline/image/author/dates, canonical, noindex omission | P4-04/05/06/07 | PHPUnit JSON-LD snapshot + schema validation; Rich Results Test manual |
| Mintlify SEO/GEO | meta/OG/Twitter/canonical, sitemap canonical, robots/Content-Signal optional, GEO lint hints | P4-04/05/07; P0-06 lint | Head snapshot tests; sitemap tests |
| Mintlify search config | field search, boosts, phrase/prefix, snippets, filters, full-page results, `searchable:false` | P0-04/05, P3-01…06 | Search unit tests (golden corpus), Playwright results page |
| Mintlify feedback/analytics | page/section/code/agent feedback, human/agent traffic, zero-result/CTR, CSV, retention | P2-01…10 | PHPUnit tables/REST/aggregation; Vitest widgets; Playwright flow |
| WCAG 2.2 AA / Mintlify accessibility | headings, focus, keyboard, contrast, alt, labels, reduced motion | P0-07/08/09, P2-04, P3-05, P5-05, P6-06 | eslint jsx-a11y, axe/Playwright, manual NVDA/keyboard pass |
| MDN viewport/overscroll + island bridge pattern | `100dvh`+fallback, `minmax(0,1fr)`, `min-height:0`, `overscroll-behavior: contain`, safe-area, token mapping light-only | P0-08/09 (UI shell), P7 components | Vitest DOM + Playwright layout suite; computed-style token tests |
| Mintlify knowledge-base ops | verification statuses/expiry/owner, review cadence, stale/zero-result audits, ownership | P0-01/02/03/06, P2-06/11 | Lint/audit CLI tests; dashboard tests |
| AI assistant (Mintlify) + GEO + Guidelines 6/7 | grounded cited answers, opt-in, provider disclosure, refusal/support routing, rate/token caps | P5-01…09 | Mocked-provider PHPUnit; Vitest assistant; readme disclosure check |
| Repo CI (`build-spa-addons`, `spa-bundle-size`, `spa-a11y`, `sync-nvoos-docs-hub`) | PCP severity 5 = 0 errors; 250 KB gzip; a11y lint; subtree sync packaging | Every phase gate; P0-10, P1-12, P2-13, P3-09, P4-12, P5-11, P6-14 | CI runs green; local PCP Docker report attached |

---

## 5. Assumptions, open questions and research caveats

1. **Mintlify is a moving target.** Capability claims are a 2026-12-18 snapshot; the plan implements the *standard shapes* (llms.txt v2.1, MCP 2025-06-18, schema.org, WCAG 2.2 AA, WordPress APIs), not vendor internals.
2. **`/.well-known/*` on shared WordPress hosts** may be intercepted by host rules or object caches. The plan treats rewrite-based discovery as preferred and REST/query-string endpoints as the guaranteed fallback; the settings/health screen reports which route works.
3. **Server-side Markdown rendering (D2)** is the largest open decision: bundling a GPL-compatible PHP parser affects ZIP size/licensing/Plugin Check. The plan schedules a 0.5-day spike inside Phase 4 before implementation, with the head-only fallback (D2b) defined so SEO can still ship.
4. **Bundle budget (250 KB gzip)** may require separate IIFE entry bundles for assistant/editor because the current esbuild `format: 'iife'` cannot code-split; the plan treats a second entry (`docs-hub-assistant.js`) as an approved pattern if needed, with CI/budget updates documented.
5. **NDS token names** verified in the SPA-UI skill and existing console bridge: `--nds-color-accent`, `--nds-color-accent-hover`, `--nds-color-border`, `--nds-color-surface`, `--nds-color-text-primary`, `--nds-font-family`, `--nds-space-{xs,sm,md}`, `--nds-transition-{fast,normal}`. Any additional NDS variables must be confirmed against the design-system addon's generated CSS before mapping; unmapped tokens keep the current `--dh-*` fallbacks.
6. **WP admin bar offset variable (`--wp-admin--admin-bar--height`)** exists in modern WP core admin-bar CSS; the implementation uses a fallback (`0px`) and additionally computes an offset filter (`nvoos_docs_hub_layout_top_offset`) so older WP branches and themes with fixed headers still work.
7. **Privacy posture decisions (D3/D4/D8/D11/D12)** are recorded as recommendations in the parent proposal; the plan assumes the recommended defaults (analytics/feedback/AI off by default; public read-only MCP + feedback tool; locked layout default; NDS auto-map light-only) and isolates each behind a settings default so a different decision changes constants, not architecture.
8. **No remote calls by default** in all phases; only the Phase 5 AI provider (opt-in) and optional GitHub PR mode (Phase 6 deferral) add remote POSTs, each gated + disclosed.

---

## 6. Sources (fetched 2026-12-18 unless noted)

**WordPress.org / WordPress Developer Resources**
- Detailed Plugin Guidelines — https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ (last updated 2026-03-11)
- REST API Handbook: Adding Custom Endpoints — https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/
- `add_rewrite_rule()` — https://developer.wordpress.org/reference/functions/add_rewrite_rule/
- `flush_rewrite_rules()` — https://developer.wordpress.org/reference/functions/flush_rewrite_rules/
- Plugin Handbook: Privacy — https://developer.wordpress.org/plugins/privacy/
- Plugin Handbook: Adding the Personal Data Exporter — https://developer.wordpress.org/plugins/privacy/adding-the-personal-data-exporter-to-your-plugin/

**Web platform**
- MDN: `<length>` (viewport units `vh`/`dvh`/`lvh`/`svh`) — https://developer.mozilla.org/en-US/docs/Web/CSS/length (modified 2026-07-08)
- MDN: `overscroll-behavior` — https://developer.mozilla.org/en-US/docs/Web/CSS/overscroll-behavior (modified 2026-10-13)

**Model Context Protocol**
- MCP specification 2025-06-18 — Server Features: Tools — https://modelcontextprotocol.io/specification/2025-06-18/server/tools

**Search / structured data**
- Google Search Central: Article (`Article`, `NewsArticle`, `BlogPosting`) structured data — https://developers.google.com/search/docs/appearance/structured-data/article (updated 2026-09-08)
- Schema.org: `TechArticle`, `BreadcrumbList`, `WebPage`, `WebSite`, `Organization` — https://schema.org/
- W3C WCAG 2.2 Quick Reference — https://www.w3.org/WAI/WCAG22/quickref/

**Mintlify**
- Knowledge base use case — https://www.mintlify.com/use-cases/knowledge-base
- Docs index — https://www.mintlify.com/docs/llms.txt · English documentation index — https://www.mintlify.com/docs/_llms/en/documentation.txt
- Create a knowledge base — https://www.mintlify.com/docs/guides/knowledge-base.md
- About knowledge bases — https://www.mintlify.com/docs/base/index.md
- Verify pages and add properties — https://www.mintlify.com/docs/base/verify-pages.md
- Docs MCP server — https://www.mintlify.com/docs/ai/model-context-protocol.md
- skill.md — https://www.mintlify.com/docs/ai/skillmd.md
- Assistant — https://www.mintlify.com/docs/assistant/index.md
- Feedback — https://www.mintlify.com/docs/optimize/feedback.md
- Search configuration — https://www.mintlify.com/docs/optimize/search.md
- SEO — https://www.mintlify.com/docs/optimize/seo.md
- GEO — https://www.mintlify.com/docs/guides/geo.md
- Accessibility — https://www.mintlify.com/docs/guides/accessibility.md
- Maintenance — https://www.mintlify.com/docs/guides/maintenance.md
- Analytics — https://www.mintlify.com/docs/analytics/index.md

**Standards / frameworks**
- llms.txt v2.1 — https://llmstxt.org/
- Diátaxis — https://diataxis.fr/
- agentskills.io specification — https://agentskills.io/specification
- Content-Signal directives — https://contentsignals.org

**Local codebase (verified)**
- `addons/docs-hub/` 0.5.3 — `readme.txt`, `esbuild.config.js`, `package.json`, `includes/block/block.json`, `includes/block/class-nvoos-docs-hub-block.php`, `includes/shortcode/class-nvoos-docs-hub-shortcode.php`, `includes/rest/class-nvoos-docs-hub-rest.php`, `includes/class-nvoos-docs-hub-sitemap-provider.php`, `includes/class-nvoos-docs-hub-indexer.php`, `includes/class-nvoos-docs-hub-plugin.php`, `uninstall.php`, `src/styles/main.css`, `src/routes/DocPage.tsx`, `src/App.tsx`, `tests/`, `src/__tests__/`
- CI: `.github/workflows/build-spa-addons.yml`, `spa-bundle-size.yml`, `spa-a11y.yml`, `sync-nvoos-docs-hub.yml`
- Playbook: `.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md`; `.agents/skills/mcp-ai-wpoos-spa-ui/SKILL.md`; `.agents/skills/mcp-ai-sdk-v2-server-ops/SKILL.md`

*End of research companion.*
