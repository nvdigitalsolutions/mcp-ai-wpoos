# NV oOS Docs Hub — Changelog

## 0.17.2 — 2026-12-21

Fix: directory links resolve to their landing page.

- **Directory links work.** A link such as `[Getting Started](getting-started/)` or `[Chat](user-guides/chat)` now resolves
  to the directory's indexed landing page — `<dir>/README.md` (repo convention; MkDocs accepts README.md as an index),
  then `<dir>/index.md`, then the directory slug itself — in the SPA (`ContentArea.tsx` `resolveLocalHref`), the
  server-side renderer (route + hash modes) and the broken-link report (an indexed directory index is no longer flagged).
  Anchors are preserved (`features/chat/#setup` → `#/features/chat/readme#setup`). Unindexed directories and
  non-markdown file links are left untouched.
- **Tests:** `src/__tests__/components.test.tsx` (6 directory-link cases) + `tests/test-indexer.php` (2) +
  `tests/test-renderer.php` (2). SPA dist rebuilt.

## 0.17.1 — 2026-12-21

Fix: callouts and inline code rendering (react-markdown v10 regression from 0.17.0).

- **Callouts render again.** `:::note` / `:::tip` / `:::warning` / `:::danger` container
  directives were flattened to plain divs because `node.data.directiveName` no longer
  survives remark-rehype into the react-markdown v10 `div` renderer. The renderer now
  reads the `data-directive` prop (the plugin's `hProperties`) and falls back to
  `node.data.directiveName` for older shapes.
- **Inline code renders inline again.** react-markdown v10 stopped passing `inline` to
  the `code` component (undefined) — every inline `code` span was routed through the
  block `CodeBlock` path (callout bodies like `:::note` turned into dark code panels).
  Inline is now detected the v10 way: no `language-*` class and no trailing newline.
- **Tests:** `src/__tests__/components.test.tsx` — callout variants + inline-code
  regressions. SPA dist rebuilt.
- **Demo content:** the Playground demo's first page now carries a frontmatter
  description (subtitle instead of a duplicated opening paragraph).

## 0.17.0 — 2026-12-19

Design system integration & branding.

- **Brand resolution (`NV_oOS_Docs_Hub_Brand`).** New class resolves the effective
  brand identity (logo light/dark, name, tagline, favicon, OG image, accent, social)
  from a single precedence chain: `nvoos_docs_hub_brand` filter → Docs Hub settings
  (`org_logo_url`, `site_title`, `site_description`, `og_image_default`) → NV oOS
  Design System Brand Kit (`nvoos_nds_brand`) → theme custom logo/site icon/name.
  Exposed to the SPA via `build_config()['brand']` (only present, non-empty keys).
- **Branded header.** The header renders a brand link (logo + wordmark) that falls
  back to the built-in “Docs” label; light/dark logo swap via `data-theme`, accent
  override (`--dh-accent-brand`), and a branded footer (name/tagline/social).
- **Expanded Design System token bridge.** `--dh-*` now maps status colours, text
  secondary, typography sizes/line-height, spacing, radius, shadows, focus ring and
  normal transition to `--nds-*` with literal fallbacks; adds a forced high-contrast
  block (`prefers-contrast: more`).
- **Tests:** `src/__tests__/brand.test.tsx`, `tests/test-brand.php`. SPA dist rebuilt.
- Docs: `README.md` filter table (`nvoos_docs_hub_brand`).

## 0.16.0 — 2026-12-19

Broken-link scope filter for links to repository files outside the indexed docs tree.

- **`nvoos_docs_hub_broken_link_out_of_scope` filter.** New filter
  `($out_of_scope, $href_path, $relative_path, $href)` allows a site to exclude
  link targets that deliberately point outside the indexed documentation corpus
  (for example `../CHANGELOG.md`, `../.context/*`, or excluded `docs/history/*`
  snapshots) from the broken-links report and the manifest count. Defaults to
  `false` — existing behaviour is unchanged.
- **Tests:** `test-indexer.php` adds `test_broken_link_out_of_scope_filter`.
- Docs: `README.md` filter table updated.

## 0.15.0 — 2026-12-19

Content-lint accuracy — plain-text handling, derived descriptions, owner and length filters.

- **Plain-text pages (`.txt`).** Lint detects the `.txt` extension and skips
  Markdown-only rules (`missing_title`, `multiple_h1`, `heading_hierarchy_skip`,
  `unlabeled_code_fence`, `image_missing_alt`, `broken_anchor`, asset checks and
  frontmatter parse errors). ASCII diagrams, narration scripts and config files
  are no longer reported as malformed Markdown.
- **Derived descriptions satisfy `missing_description`.** The lint engine reads
  each manifest entry's `description` (frontmatter or excerpt derived by the
  indexer) and mirrors the indexer's opening-paragraph fallback for unsaved
  editor previews. Warning message is now "Page has no description (frontmatter
  description or opening paragraph)."
- **`nvoos_docs_hub_default_owner` filter.** New filter
  `($owner, $slug, $relative_path)` supplies the default owner for pages without
  a frontmatter `owner`. Applied by both the indexer (stored on the manifest
  entry and reflected in audit ownership counts) and the lint engine (clears
  `missing_owner`).
- **`nvoos_docs_hub_lint_max_words` filter.** New filter
  `($max_words, $slug, $relative_path)` adjusts the `page_too_long` word limit
  (default 5,000); return `0` to disable the check for a page.
- **`nvoos_docs_hub_lint_search_truncation_warning` filter.** New filter
  `($record, $summary)` lets a site acknowledge an expected search-bundle
  truncation and omit the manifest `search_index_truncated` lint warning; the
  bundle's `truncated` flag and `nvoos_docs_hub_search_index_truncated` action
  are unchanged.
- **Inline-code anchor false positives fixed.** In-page anchor detection runs on
  the line with inline code spans removed, so prose documenting `](#...)` is no
  longer reported as a broken anchor.
- **Tests:** `test-lint.php` covers plain-text skipping, retained Markdown rules,
  inline-code anchors, derived descriptions, the default-owner filter (lint and
  manifest) and the max-words filter; `test-editor-rest.php` preview lint
  expectation updated.
- Docs: `docs/metadata-schema.md` lint table and `README.md` filter table updated.

## 0.14.0 — 2026-12-19

Knowledge-base navigation — nested collapsible sidebar folder tree.

- **Sidebar folder tree (`src/components/Sidebar.tsx`).** Page slugs are now
  organised into nested collapsible folders per manifest group
  (`features/ai-providers/gemini/overview` renders as Features → AI Providers →
  Gemini → Overview) instead of a flat list. Root-level pages stay at the top
  of each group, folders sort before pages alphabetically, and folder labels
  are prettified with an acronym map (AI, API, MCP, REST, SPA, UI, UX, …).
- **Progressive disclosure.** Folders start collapsed unless they contain the
  active page; folders containing the current route auto-expand and clicking a
  folder toggles it. Top-level plugin/source groups remain collapsible and
  open by default. Accessible `aria-expanded` buttons with a focus-visible
  outline and a caret hidden from screen readers.
- **Styling (`src/styles/main.css`).** New folder-tree styles
  (`.dh-sidebar-folder*`, `.dh-sidebar-list`) with indented children, a left
  guide border and uppercase folder labels.
- **Tests:** new `src/__tests__/sidebar.test.tsx` (4 tests: label prettifying,
  tree building, collapsed-by-default + toggle, auto-expand of active
  ancestors); `navigation.test.tsx` and `router-mode.test.tsx` updated to
  expand the Features folder before navigating to nested pages.
- Rebuilt `assets/dist/docs-hub.js` and `assets/dist/docs-hub.css`; version
  0.14.0.

## 0.13.0 — 2026-12-18

Knowledge-base parity — Phase 6.5: optional GitHub PR authoring mode (P6-10).

- **GitHub PR authoring service (`includes/class-nvoos-docs-hub-github-pr.php`).**
  New `NV_oOS_Docs_Hub_GitHub_PR`: opt-in setting `github_pr_mode_enabled`
  (default off) and a write-scoped GitHub token stored separately in the
  non-autoloaded option `nvoos_docs_hub_github_write_token` or the
  `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant (constant wins). The token is
  masked to the last 4 characters in the settings, never localized to JS,
  never returned in settings arrays or errors, any echoed token is redacted
  from provider messages, and it is deleted on uninstall.
- **Propose flow.** `propose( $slug, $content, $frontmatter, $args )` composes
  the Markdown document (1 MB cap), resolves the base branch — the configured
  remote-repo ref when it names an existing branch, otherwise the repository
  default branch — creates branch `nvoos-docs-{slug}-{UTC timestamp}`, reads
  the file SHA on the new branch, commits the updated file through the GitHub
  Contents API and opens a pull request (never merged). Titles, change
  summaries and PR bodies are sanitized; repository paths (`sanitize_repo_path`)
  and branch names (`sanitize_branch_name`) are validated; return payload
  includes `owner`, `repo`, `path`, `base`, `branch`, `title`, `pr_number`,
  `pr_url`, `commit` and `message`.
- **Transport hardening.** Fixed `https://api.github.com` host allowlist
  (`validate_api_url` rejects other hosts, non-HTTPS, credentials and
  non-443 ports), `wp_safe_remote_request()` with no cookies, redirects
  disabled, 20 s timeout, 1 MB response cap and `X-GitHub-Api-Version:
  2022-11-28`. Sanitized error mapping: `github_auth` (401), `github_forbidden`
  (403), `github_rate_limited` (403 with zero remaining quota or 429; HTTP 429
  + `retry_after`), `github_not_found` (404), `file_not_found`,
  `branch_exists` (422 “already exists”), `github_conflict` (409),
  `github_unprocessable` (422), `github_unavailable` (5xx), `github_timeout`,
  `github_unreachable`, `github_malformed`, `github_response_too_large` and
  pre-flight `pr_disabled`, `pr_token_missing`, `not_remote`, `too_large`.
- **Remote metadata plumbing.** `NV_oOS_Docs_Hub_Remote_Repo` entries now
  include `repo_path` (full repo-relative path) and the indexer carries
  `repo_owner`, `repo_name`, `repo_ref` and `repo_path` into the manifest
  slug map for remote pages (with a `remote_url` parsing fallback for older
  cached manifests). `list_pages()`, `read_for_edit()` and `remote_meta()`
  expose cached remote pages without making GitHub requests.
- **Editor REST.** New route `POST /editor/propose` (permission: editor
  enabled + `nvoos_docs_edit` + `wp_rest` nonce; additionally requires PR
  authoring enabled with a token and an explicit `confirm` flag →
  `confirmation_required` otherwise; `Cache-Control: no-store`). `GET
  /editor/pages` appends remote pages (`propose: true`, `editable: false`,
  `remote` metadata) and a `github_pr: { enabled, available }` block when PR
  authoring is available; local pages gain `editable: true`, `propose: false`.
  `GET /editor/page?slug=` returns remote pages read-only for proposing. The
  shared `prepare_frontmatter()` helper now backs both save and propose.
- **Docs Editor UI (`includes/admin/class-nvoos-docs-hub-editor.php`,
  `assets/admin/docs-hub-editor.js`).** Remote pages show a **GitHub PR**
  badge in the page list and a remote-page notice; **Publish**, **Save draft**,
  **Insert media** and **Rename** are hidden/disabled for them while **Propose
  change** is shown. Clicking it opens an explicit confirmation dialog, calls
  `POST /editor/propose` with `confirm: true`, and displays a result notice
  linking to the opened pull request (`pr_number`, `branch`, `pr_url`). New
  localized strings via `NVOOS_DH_EDITOR` (no inline scripts).
- **Settings UI (`includes/admin/class-nvoos-docs-hub-settings.php`).** New
  **GitHub PR Authoring** section with `github_pr_mode_enabled` and a masked
  write-token field (empty keeps the saved token; clear checkbox removes it;
  constant-defined notice when `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` is set).
- **Audit, privacy and uninstall.** `NV_oOS_Docs_Hub_Edit_Log` accepts the
  `propose` action and stores sanitized `branch` and `pr_url` metadata (never
  page content); the privacy exporter adds the `Proposed change` label plus
  **Branch** and **Pull request** fields; `uninstall.php` deletes
  `nvoos_docs_hub_github_write_token`.
- **Tests & docs:** new `tests/test-github-pr.php` (17 tests, mocked HTTP via
  `pre_http_request`); extended `test-editor-rest.php`, `test-editor-admin.php`,
  `test-edit-log.php` and `test-privacy.php`; `docs/editor.md` documents GitHub
  PR authoring (was “deferred”); readme Features, FAQ, Privacy, External
  Services, Changelog and Upgrade Notice updated; version 0.13.0.

## 0.12.0 — 2026-12-18

Knowledge-base parity — Phase 6: authoring & contribution workflow (Docs Editor).

- **Capability, settings & safe writer
  (`includes/class-nvoos-docs-hub-writer.php`).** New opt-in **Docs Editor**
  (`editor_enabled`, default off) with `editor_editable_sources`
  (`['uploads']`, always intersected with the writable allowlist) and
  `revisions_max` (1–100, default 20). Capability `nvoos_docs_edit` is mapped
  through `map_meta_cap` to `manage_options` (filters
  `nvoos_docs_hub_edit_capability` and `nvoos_docs_hub_editable_sources`).
  `NV_oOS_Docs_Hub_Writer` is the only class that mutates content files:
  lowercase relative `.md` paths, no leading slash/`..`/`//`, depth ≤ 6 and
  length ≤ 200, `is_link()` checks on every existing segment, realpath
  containment inside the uploads content root, atomic temp-file + `rename()`
  writes, 1 MB cap, deterministic YAML frontmatter serialization preserving
  unknown keys, no-op detection, and `WP_Error` codes (`invalid_path`,
  `not_editable`, `too_large`, `already_exists`, `write_failed`, `not_found`,
  `invalid_slug`, `invalid_content`, `invalid_root`, `read_failed`). Helpers:
  `create()`, `update()`, `rename()` (adds the old slug to `aliases`),
  `read_for_edit()`, `move_slug()`, `list_pages()`, `allowed_root()`.
- **Revisions store (`includes/class-nvoos-docs-hub-revisions.php`).**
  `snapshot()` before every update/rename/restore into
  `uploads/nvoos-docs-hub/revisions/{slug-with-__}-{md5-8}/{id}.md` plus a
  `{id}.json` sidecar (`slug`, `user_id`, `message`, `created_at`,
  `timestamp`, `bytes` — never page content). Revision ID format
  `Ymd\THis\Z-u{user_id}-{6hex}`; newest-first `list_for()`; bounded
  line-based LCS `diff()` (1200 lines / 250,000 cells / 2000 changes);
  `restore()` snapshots the current file first and writes atomically;
  retention prunes to `revisions_max` (filter `nvoos_docs_hub_revisions_max`);
  `move_slug()` and `delete_all()` for rename and uninstall.
- **Editor REST controller (`includes/rest/class-nvoos-docs-hub-editor-rest.php`).**
  Nine routes under `nvoos-docs/v1`: `GET /editor/pages`, `GET /editor/page`,
  `POST /editor/save` (create with `new_path` or update with `slug`, optional
  `status` and `message`; returns `unchanged`, `revision_id`, `lint`,
  `status`, `saved_at`, `rebuild`), `POST /editor/preview` (sanitized HTML via
  `NV_oOS_Docs_Hub_Renderer`), `GET /editor/revisions`, `GET /editor/diff`,
  `POST /editor/restore`, `POST /editor/rename` and `POST /editor/media`.
  Permission order: `editor_disabled` → `forbidden` → `invalid_nonce` (all
  403); every response carries `Cache-Control: no-store`; submitted
  frontmatter is recursively sanitized (depth ≤ 4, keys `[A-Za-z0-9_-]`
  ≤ 64 chars) and enum-validated (`status`, `type`, `verification.status`);
  lint runs on save through new `NV_oOS_Docs_Hub_Lint::lint_one()`
  (`includes/class-nvoos-docs-hub-lint.php`); save/restore/rename enqueue the
  async rebuild.
- **Admin Docs Editor screen (`includes/admin/class-nvoos-docs-hub-editor.php`,
  `assets/admin/docs-hub-editor.js`, `assets/admin/docs-hub-editor.css`).**
  New **Settings → Docs Editor** page
  (`options-general.php?page=nvoos-docs-hub-editor`) gated by
  `NV_oOS_Docs_Hub_Writer::CAPABILITY`; searchable page list + **New page**,
  Markdown textarea with labelled frontmatter fields, live lint panel,
  server-sanitized preview toggle, draft/publish buttons with pending state,
  revisions list with diff and restore, rename, `wp.media` insert-media,
  rebuild status polling `GET /rebuild/status` every 1.5 s (max 20 attempts)
  and the 20 most recent edit-log entries. Assets are enqueued only on this
  screen (settings-page assets skipped there); `wp_enqueue_media()` only when
  the user has `upload_files`; no inline scripts; localized strings via
  `window.NVOOS_DH_EDITOR`; beforeunload dirty guard.
- **Media uploads & relative assets (`includes/class-nvoos-docs-hub-media.php`).**
  `NV_oOS_Docs_Hub_Media` accepts `png`, `jpg`, `jpeg`, `webp`, `gif`, `avif`
  up to 5 MB (`nvoos_docs_hub_media_max_bytes`), rejects SVG/executables
  (`unsupported_type` 415, `too_large` 413, `missing_file` 400), verifies the
  detected MIME with `wp_check_filetype_and_ext()`, sanitizes directory
  segments (depth ≤ 6), writes atomically and names uniquely (`-2`, `-3`…).
  `NV_oOS_Docs_Hub_Routes` adds query var `nvoos_docs_asset` and a `_assets`
  rewrite rule before the page/Markdown rules; assets are served via
  `serve_request()` (200/304/404, `Cache-Control: public, max-age=86400`,
  `X-Content-Type-Options: nosniff`, weak ETag, `Last-Modified`,
  `If-None-Match`), skip the rate limiter and never enter the page index.
  `NV_oOS_Docs_Hub_Renderer` gains an `asset_base_url` argument and rewrites
  relative image sources in Markdown images and links; the SPA
  (`src/components/ContentArea.tsx`) exports `resolveLocalAssetSrc()` and
  overrides `img` (`loading="lazy"`, `decoding="async"`, `alt` always set).
  New lint codes `unsupported_asset`, `missing_asset`, `oversized_asset`
  (disk checks limited to uploads pages and unsaved editor content).
- **Rebuild-on-publish.** Successful save/restore/rename enqueues
  `NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async()`; unchanged saves skip the
  rebuild; the editor polls `GET /rebuild/status` and shows
  Queued → Building → Published (or failure) with a link to the settings
  rebuild panel.
- **"Edit this page" link (`src/components/PageFooter.tsx`,
  `src/routes/DocPage.tsx`, shortcode config).** `build_config()` adds
  `editor_enabled`, `can_edit` (true only when the editor is enabled and the
  user has `nvoos_docs_edit`) and `editor_url_template`
  (`wp-admin/options-general.php?page=nvoos-docs-hub-editor&slug={slug}`);
  editors see **✏ Edit this page** (added to `get_strings()`), everyone else
  keeps the existing GitHub edit link and never receives an editor URL.
- **Edit audit log, privacy & uninstall (`includes/class-nvoos-docs-hub-edit-log.php`).**
  `NV_oOS_Docs_Hub_Edit_Log` keeps a 200-entry ring buffer in the
  non-autoloaded option `nvoos_docs_hub_edit_log` (`time`, `user_id`, `slug`,
  `action` create/update/rename/restore, optional `meta`; never page content)
  with `record()`, `recent()`, `entries_for_user()`, `anonymise_user()` and
  `clear()`. Privacy policy content explains the log; `export_personal_data()`
  adds the matching user's entries (`group_id: nvoos-docs-hub-edits`); the
  eraser anonymises the user link and reports the count; `uninstall.php`
  deletes the edit-log option and the revisions tree via
  `Revisions::delete_all()`.
- **Filters:** `nvoos_docs_hub_edit_capability`,
  `nvoos_docs_hub_editable_sources`, `nvoos_docs_hub_revisions_max`,
  `nvoos_docs_hub_media_max_bytes`, `nvoos_docs_hub_media_extensions`,
  `nvoos_docs_hub_asset_base_url`.
- **Tests & docs:** new PHPUnit suites `test-writer.php`,
  `test-revisions.php`, `test-editor-rest.php`, `test-editor-admin.php`,
  `test-media.php`, `test-edit-log.php`, plus updated `test-frontmatter.php`,
  `test-privacy.php` and `test-shortcode.php`; new Vitest files
  `src/__tests__/assets.test.tsx` and `src/__tests__/footer.test.tsx`; docs
  at `docs/editor.md`; readme FAQs, Privacy, Changelog and Upgrade Notice
  updated; version 0.12.0.
- **Deferred:** optional GitHub PR authoring mode (P6-10) is documented in
  `docs/editor.md` and not included in this release; `External Services` is
  unchanged (no new outbound HTTP calls).

## 0.11.0 — 2026-12-18

Knowledge-base parity — Phase 5: opt-in AI documentation assistant with citations.

- **Assistant settings & secret storage (`includes/assistant/class-nvoos-docs-hub-assistant-settings.php`).**
  New **AI Assistant** settings section: mode (`off` | `nvoos` | `byok`,
  default `off`), provider (`openai_compat` | `anthropic` | `gemini` |
  `ollama`), model, base URL, API key, starter questions (max 6 × 160
  chars), support email/URL, max tokens (100–2000, default 700), daily
  request cap (0 = unlimited), timeout (5–120 s, default 30) and an
  admin **Test connection** button. The API key lives in the non-autoloaded
  option `nvoos_docs_hub_assistant_key` or the
  `NVOOS_DOCS_HUB_ASSISTANT_KEY` constant (constant wins), is masked to the
  last 4 characters in the UI, is never localized to JS, never returned in
  settings arrays or error messages, and is deleted on uninstall.
  `nvoos` mode is only selectable when the NV oOS base plugin is active; an
  unavailable mode is forced back to `off` with a scoped settings error.
- **Provider interface & HTTP base (`includes/assistant/interface-nvoos-docs-hub-assistant-provider.php`,
  `abstract-nvoos-docs-hub-assistant-provider.php`).** Shared transport for
  the BYO adapters: endpoint validation (HTTPS required except loopback
  hosts), `wp_safe_remote_post` (or `wp_remote_post` for loopback),
  no cookies, redirects disabled, 256 KB response cap, site + plugin
  User-Agent, and `WP_Error` mapping for auth, rate-limit (status 429),
  bad request, unavailable, timeout, unreachable, oversized and malformed
  responses without echoing the API key.
- **BYO provider adapters.** `openai_compat` (`POST {base}/chat/completions`,
  default `https://api.openai.com/v1`), `anthropic` (`POST
  https://api.anthropic.com/v1/messages`, `anthropic-version: 2023-06-01`),
  `gemini` (`POST {base}/models/{model}:generateContent`, key in the
  `x-goog-api-key` header — never in the URL) and `ollama` (`POST
  {base}/api/chat`, `stream: false`, default `http://127.0.0.1:11434`).
- **NV oOS provider adapter (`class-nvoos-docs-hub-assistant-provider-nvoos.php`).**
  Uses the base plugin's documented `wp_mcp_ai_get_language_model_router()`
  → `create_chat_completion()` path when active (isolated in this adapter,
  with `nvoos_docs_hub_assistant_nvoos_router` and
  `nvoos_docs_hub_assistant_nvoos_options` filters); maps router `WP_Error`s
  to the shared assistant error codes.
- **Orchestrator (`class-nvoos-docs-hub-assistant.php`).** Retrieval via
  `NV_oOS_Docs_Hub_Search::search_chunks()` limited to pages the visitor can
  read (max 8 excerpts, max 2 per page, dedupe by slug + anchor, fallback to
  the current page's chunks), prompt builder with a filtered system prompt
  and `<doc index slug title url>` excerpt delimiters (excerpt text is
  neutralized against delimiter injection), citation extraction limited to
  the `[n]` references present in the answer, refusal handling with support
  routing when no excerpt matches, history capped at 6 turns × 1,200 chars,
  per-IP/per-site rate limiting (`assistant` bucket) plus an optional daily
  request cap, and `ai_answer` / `ai_feedback` event recording (question text
  stored only when the opt-in `analytics_store_questions` setting is on).
- **REST endpoints (`includes/rest/class-nvoos-docs-hub-rest.php`).**
  `POST /assistant/ask` (public, 404 when disabled, validation, 32 KB body
  cap, `Cache-Control: no-store`, 429 with `Retry-After`),
  `POST /assistant/test` (admin + nonce) and `POST /assistant/feedback`
  (thumbs up/down → `ai_feedback` event + feedback kind `ai`).
  `POST /feedback` now accepts `kind=ai`.
- **Frontend UI.** Header **Ask AI** button (only when enabled), accessible
  right-side drawer (`role="dialog"`, focus in, Tab trap, Escape close,
  focus return, `aria-live` message log), starter question chips,
  **Ask about this page** with selected-text context, `[n]` citation links,
  Sources list, support links on refusals, thumbs feedback, typing state,
  plain-text (React-escaped) answers, localized strings, mobile full-width
  drawer and reduced-motion support; new
  `[nvoos_docs_assistant theme="auto" show_starters="1"]` shortcode and
  `nvoos/docs-assistant` block for standalone inline embedding.
- **Analytics & Insights.** New `ai_tokens` and `ai_cited` metrics,
  `ai_answer` / `ai_refusal` / `ai_feedback` events, **Assistant** tab in
  Docs Hub Insights (answers, refusals, tokens, feedback up/down,
  satisfaction, top cited pages, recent refusals, recent feedback) and
  `dataset=assistant` CSV export.
- **Filters.** `nvoos_docs_hub_assistant_system_prompt`,
  `nvoos_docs_hub_assistant_provider`,
  `nvoos_docs_hub_assistant_rate_limit`,
  `nvoos_docs_hub_assistant_nvoos_available`,
  `nvoos_docs_hub_assistant_nvoos_router`,
  `nvoos_docs_hub_assistant_nvoos_options`.
- **Docs.** New `docs/assistant.md`; `readme.txt` External Services and
  Privacy sections disclose the optional provider hosts, data sent and key
  storage; `README.md` and this changelog updated.

## 0.10.0 — 2026-12-18

Knowledge-base parity — Phase 4: real URLs, SEO/GEO and structured data.

- **Route mode (`class-nvoos-docs-hub-router.php`).** New `route_mode_enabled`
  setting (on for fresh installs, off for upgrades) serves every public page at
  `/{base}/{slug}` (base = `route_base`, default `docs`) as a self-contained
  HTML5 document: `<title>`, meta description, canonical, robots, Open Graph /
  Twitter cards, keywords, prev/next, schema.org JSON-LD, stylesheet/script
  tags for the docs-hub bundle, and a pre-rendered `<article
  class="dh-prerender">` inside the SPA mount so crawlers and no-JS visitors
  see the full content. The SPA hydrates on top in BrowserRouter mode; hash,
  shortcode, block and island modes are unchanged. Rewrite rules are ordered
  search → page after the `.md` rules and the soft-flush version seed now
  includes the route-mode flag.
- **Server-side renderer (`class-nvoos-docs-hub-renderer.php`).** Hand-rolled
  Markdown→HTML renderer (decision D2: no new dependency) covering headings
  (github-slugger-compatible ids with duplicate suffixes matching the indexer
  TOC), paragraphs, bold/italic/strikethrough, inline code, fenced code blocks
  with language class, nested ordered/unordered and task lists, GFM tables,
  blockquotes, horizontal rules, links/images with a protocol allowlist,
  `:::note|tip|warning|danger` callouts, and internal `.md` link rewriting to
  route URLs (route mode) or hash routes. Raw HTML is escaped and the output is
  filtered through an explicit `wp_kses()` allowlist. Rebuilds attach
  `content_html` (capped at 1 MB, filter `nvoos_docs_hub_rendered_html_max_bytes`)
  plus mode/base metadata to page payloads; the router falls back to rendering
  on the fly when stored HTML is missing or stale.
- **SEO head (`class-nvoos-docs-hub-seo.php`).** Title with separator filter,
  description (frontmatter or content excerpt ≤ 155 chars), canonical
  (frontmatter override supported), robots (`noindex, follow` for
  hidden/noindex/draft/audience/context; `index, follow, max-image-preview:large`
  otherwise), OG/Twitter (default or frontmatter `og_image`), keywords from
  keywords + tags, prev/next links and site icon.
- **JSON-LD `@graph`.** Organization, WebSite, WebPage, BreadcrumbList and
  TechArticle with stable `@id`s, ISO 8601 `dateModified`/`datePublished`,
  author/publisher references, image, `inLanguage` and appended frontmatter
  `structuredData` entities (must include `@type`). Omitted entirely for
  noindex pages. Encoded with `JSON_HEX_TAG` so `</script>` cannot break out.
- **Canonical sitemap.** The WordPress sitemap provider now emits route URLs
  with `lastmod` and excludes hidden/noindex/audience-restricted pages; when
  route mode is off it returns no entries (never `#/` fragments).
- **Redirects (`class-nvoos-docs-hub-redirects.php`).** Frontmatter `aliases`
  (and legacy `redirect_from`) plus rename history (`slug-history.json`, last
  200 entries, recorded during sync and chunked rebuilds by matching source +
  relative path) return 301 to the current page or `.md` URL with loop
  protection (max 2 hops) and visibility checks. New CLI command
  `wp nvoos-docs redirects [--format=table|json]`.
- **Caching & negotiation.** Weak ETags + `If-None-Match` → 304 on HTML pages
  and the search route, `Vary: Accept`, `Link` headers, and `Accept:
  text/markdown` on page URLs serves the Markdown export (recorded as an agent
  read).
- **Search route.** `/{base}/search` serves a noindex HTML shell (title
  "Search — {site}", `<noscript>` form) that boots the SPA results page;
  excluded from sitemaps and JSON-LD.
- **Settings & docs.** New **Routing & SEO** section (`route_mode_enabled`,
  `og_image_default`, `org_name`, `org_logo_url`); reference at
  `docs/routing-and-seo.md`; `docs/agent-ready.md` updated with route URLs and
  Accept negotiation; readme Features/FAQ/Changelog/Upgrade Notice updated.
- **SPA.** `router: 'browser'` support (BrowserRouter with the route base as
  basename), `initial_route` for MemoryRouter fallbacks, internal `.md` links
  rewritten to route URLs, and `.dh-prerender` styling.

## 0.9.0 — 2026-12-18

Knowledge-base parity — Phase 3: Search 2.0.

- **Index v2 (`class-nvoos-docs-hub-search-indexer.php`).** New schema v2 search
  bundle stored as `search-bundle.json` alongside the legacy `search-index.json`
  rows (both carry the same docs). Markdown is chunked at `##`/`###` headings
  with github-slugger-compatible anchors (duplicate headings get `-1`, `-2`
  suffixes), fenced code blocks stay atomic, chunks are capped at 600 chars
  (filter `nvoos_docs_hub_search_chunk_max_chars`), merged at 80 chars, and
  capped at 200 per page (filter `nvoos_docs_hub_search_chunks_per_page`).
  Inline Markdown is stripped while keeping code tokens; `searchable: false`
  and hidden pages are excluded. The bundle stores `doc_freq` + `total_docs`
  for IDF, `schema` and `cache_version`. An 8 MB size budget (filter
  `nvoos_docs_hub_search_index_max_bytes`) trims trailing chunks, then chunks,
  then whole documents in deterministic low-boost order, sets `truncated`, fires
  `nvoos_docs_hub_search_index_truncated` and records a
  `search_index_truncated` lint warning. Sync rebuild, the chunked pipeline and
  cache staging promotion all produce the v2 bundle.
- **Search engine (`class-nvoos-docs-hub-search.php`).** Query normalisation,
  stopword filtering (~65 words, filter `nvoos_docs_hub_search_stopwords`),
  quoted phrases, exact/prefix matching, bounded Damerau–Levenshtein typo
  tolerance (terms ≥ 4 chars, distance 1–2, candidate vocabulary capped at 500,
  filter `nvoos_docs_hub_search_fuzzy` + `search_fuzzy_enabled` setting),
  synonym expansion at 0.7× weight (filter `nvoos_docs_hub_search_synonyms` +
  `search_synonyms` setting). Field weights title 10 / keywords 6 /
  description 5 / headings 4 / body 1 (filter `nvoos_docs_hub_search_weights`)
  with `1 + log(tf)` × IDF × clamped boost (0.1–10). Results rank by group
  (title 4 > heading/phrase 3 > body 2), then score, then title, then slug.
  Best-chunk snippets (240 chars, ±80 context) carry character-offset
  `highlights`. Result shape: `slug,title,description,snippet,highlights,anchor,
  score,match_type,url,md_url,source,plugin_name,type,excerpt`. Supports
  `limit` 1–50, `offset`, `source`, `tag`, `type`. `search_chunks()` returns
  `{slug,title,anchor,text,url,score}` for retrieval use in Phase 5. Legacy v1
  index rows (no chunks) search via their excerpt.
- **REST `/search`.** Delegates to the engine, adds `offset`, `source`, `tag`
  and `type` (invalid type → 400 `invalid_type`), returns
  `{results,total,query,limit,offset,fallback?}`, defaults `limit` to the
  `search_max_results` setting (max 50), adds a weak ETag per cache version +
  query hash with `If-None-Match` → 304 on public responses and keeps the
  existing `Cache-Control` policy and search logging.
- **MCP `search`.** Delegates to the same engine for parity with REST, accepts
  optional `offset`, and preserves visibility and `source`/`tag` filters.
- **Results page & combobox (SPA).** New `/search` route (`HashRouter`
  `#/search?q=…` and island `MemoryRouter`) renders a heading, result count,
  source/type/tag filters from the manifest, result cards with highlighted
  snippets rendered as React marks (never `dangerouslySetInnerHTML`), anchor
  deep links, 10-per-page pagination, empty/error/loading states and a retry.
  `SearchBox` adopts WAI-ARIA combobox attributes (`role="combobox"`,
  `aria-expanded`, `aria-controls`, `aria-activedescendant`,
  `aria-autocomplete="list"`) and a “See all N results” footer. FlexSearch
  fallback results now carry `snippet` and `anchor` for shape parity.
- **Settings & docs.** New **Search** settings section (maximum results 1–50,
  typo tolerance, results page toggle, synonym rules `term => a, b`), full
  reference at `docs/search.md`, readme/README updated.

## 0.8.0 — 2026-12-18

Knowledge-base parity — Phase 2: feedback, privacy-first analytics & knowledge health.

- **Schema (`class-nvoos-docs-hub-events-installer.php`).** `dbDelta` installs
  or upgrades `{prefix}nvoos_docs_feedback` (adds `dismissed_at`,
  `section_anchor`, `code_hash`, `page_url`, `source_class`, `status`),
  `{prefix}nvoos_docs_events` and `{prefix}nvoos_docs_daily`; schema version
  recorded in `nvoos_docs_hub_db_version` and upgraded on `admin_init` and
  activation. `uninstall.php` drops all three tables, options and transients.
- **Privacy-first events (`class-nvoos-docs-hub-events.php`).** Traffic
  classification (`human` / `agent` / `crawler` / `unknown`) from `Accept`,
  user-agent regexes (filter `nvoos_docs_hub_agent_user_agents`) and request
  URI; `POST /events` batch ingestion (max 25, ≤ 16 KB, 60/min per IP,
  `Sec-GPC`/`DNT` respected); write-time daily upserts for page views, pages
  viewed, searches, zero-result searches, clicks, feedback and AI answer
  metrics; retention pruning (`analytics_retention_days`, 1–365, default 90)
  via daily `nvoos_docs_hub_prune_events`. No IP addresses or user agents are
  stored.
- **Feedback API & UI.** `POST /feedback` (kinds page/section/code/suggestion,
  rating and/or comment, optional anchor/hash/URL/reason/email, honeypot,
  origin check, 20/min per IP), admin `GET /feedback` with filters and
  pagination, `POST /feedback/dismiss` (nonce + dismissal column). New React
  `Feedback` widget: page prompt + comment form, compact section widgets after
  `##` headings and code widgets under fenced blocks (per `feedback_types`),
  sessionStorage dedupe, accessible live regions and localized strings.
- **Insights & CSV (`class-nvoos-docs-hub-analytics.php`,
  `admin/class-nvoos-docs-hub-insights.php`).** Settings → Docs Hub Insights
  with Traffic, Search, Feedback and Content health tabs, 7/30/90-day presets
  plus custom dates, CSS bars, dismiss actions and 5-minute transient cache
  (filterable TTL). `GET /insights/export` streams CSV for events, feedback and
  searches with spreadsheet formula-injection escaping. Capability is
  filterable (`nvoos_docs_hub_insights_capability`, default `manage_options`).
- **Search/click/agent logging.** `record_search()` on the REST search
  endpoint and MCP `search` tool; client `page_view` and `search_click` events
  from the SPA; `page_read` events for Markdown export, `llms.txt`/`llms-full.txt`
  and MCP `read_page`, all classified as `agent`.
- **Content health (`class-nvoos-docs-hub-audit.php`).** Audit snapshot
  combining expired verification, stale pages (per-page `review_interval_days`
  or the global setting), unowned pages, broken links and lint counts; refreshed
  during rebuild finalization and daily `nvoos_docs_hub_audit_cron`; scoped
  expired-verification admin notice with dismissal. `Audit::verify()` writes
  the frontmatter `verification` block (`status`, `expiresAt`, `verifiedAt`,
  `verifiedBy`, preserving `owner`) atomically with symlink/path containment and
  source allowlist (uploads by default; filters `nvoos_docs_hub_verify_sources`,
  `nvoos_docs_hub_verify_base_dir`).
- **CLI.** `wp nvoos-docs audit [--format=json|table] [--strict]`,
  `verify <slug> [--days=N] [--status=verified|outdated|not_verified] [--no-verify]`,
  and `stats [--days=N] [--format=json|table]`.
- **Privacy (`class-nvoos-docs-hub-privacy.php`).** Suggested privacy policy
  content, personal-data exporter (200/page, group "Docs Hub feedback") and
  eraser (anonymises comment/email/meta, keeps aggregate counts).
- **Settings.** New **Analytics & Feedback** section: `analytics_enabled`,
  `analytics_retention_days`, `feedback_enabled`, `feedback_types`,
  `feedback_collect_email` — all off by default except page kind.
- **Docs.** New `docs/analytics-privacy.md`; readme Privacy section, FAQ,
  External Services, changelog and upgrade notice; this changelog and README.
- **Fixes.** `Feedback::query()` now defaults `per_page` to 20 when passed 0;
  `Analytics::clear_cache()` and `Rate_Limiter::reset_all()` delete transients
  through the WordPress API so persistent object caches stay consistent.

## 0.7.0 — 2026-12-18

Knowledge-base parity — Phase 1: agent-ready surface.

- **`llms.txt` / `llms-full.txt` (`class-nvoos-docs-hub-llms.php`).**
  Visibility-filtered directory and full-text endpoints with ETag/304,
  `text/markdown`, `X-Content-Type-Options: nosniff`, signature-aware
  caching, a 2 MB configurable size guard for `llms-full.txt` (413 when
  exceeded), and pretty (`/llms.txt`, `/docs/llms.txt`) and REST fallbacks.
- **Markdown export (`class-nvoos-docs-hub-markdown.php`).** Per-page
  Markdown at `/docs/{slug}.md` and `/wp-json/nvoos-docs/v1/pages/{slug}.md`
  with frontmatter stripped by default (`?frontmatter=1` includes it), `Link`
  headers (`alternate` + `describedby`), ETag/304 and 404 for unknown or
  unauthorized pages.
- **Docs MCP server (`includes/mcp/`).** Stateless JSON-RPC 2.0 over HTTP at
  `POST /mcp` (and `/wp-json/nvoos-docs/v1/mcp`): `initialize` with protocol
  version negotiation, `notifications/initialized`, `ping`, `tools/list` and
  `tools/call`. Tools: `search`, `read_page` (slug/path, section anchor,
  truncation), `list_pages` and `submit_feedback`. Includes `-32700`/`-32600`/
  `-32601`/`-32602` error semantics, `isError` tool results, 64 KB body cap
  (413) and 429 rate limiting with `Retry-After`.
- **Discovery and `skill.md`.** `/.well-known/mcp`, `mcp.json`,
  `server-card.json` and `server-cards.json` documents (plus REST fallbacks),
  and `skill.md` generated from settings/manifest with an optional explicit
  ≤ 64 KB override file (filter `nvoos_docs_hub_skill_file`).
- **Feedback store (`class-nvoos-docs-hub-feedback.php`).** Dedicated
  `{prefix}nvoos_docs_feedback` table installed on activation/upgrade,
  target normalization (slug, path, `.md` URL, full URL) and validated
  inserts (rating clamp, comment cap, sanitized anchor/hash/email).
- **Rate limiter (`class-nvoos-docs-hub-rate-limiter.php`).** Transient
  fixed-window buckets (`mcp`, `feedback`, `events`, `routes`) keyed by a
  salted IP hash and site counter; filter `nvoos_docs_hub_rate_limits`.
- **Pretty routes (`class-nvoos-docs-hub-routes.php`).** Rewrite rules for
  the agent-ready files, a configurable `route_base` with page/reserved-slug
  collision detection, query vars, `template_redirect` dispatch and a
  versioned soft flush (flush runs only when the rule set changes).
- **Connect AI menu (`src/components/ConnectMenu.tsx`).** Header menu with
  Copy MCP server URL, Copy install command, View llms.txt and View this page
  as Markdown; accessible menu-button keyboard contract, clipboard fallback,
  localized labels and per-surface config gating.
- **Settings.** New `site_title`, `route_base`, `llms_txt_enabled`,
  `llms_full_enabled`, `llms_full_max_bytes`, `skill_md_enabled` and
  `mcp_enabled` settings.
- **Docs.** New `docs/agent-ready.md` endpoint/tool/client reference.
- **Tests.** New PHPUnit suites `test-llms.php`, `test-markdown-export.php`,
  `test-routes.php`, `test-mcp.php`, `test-mcp-tools.php`,
  `test-feedback-store.php`, `test-discovery.php`, `test-skill.php`; new
  Vitest suite `connect-menu.test.tsx`.

## 0.6.0 — 2026-12-18

Knowledge-base parity — Phase 0: structured metadata, visibility, content
linting, a viewport-locked app shell, localized UI and the design-system
token bridge.

- **Frontmatter v2 (`class-nvoos-docs-hub-frontmatter.php`).** New fields —
  `description`, `tags`, `keywords`, `type`, `status`, `audience`, `owner`,
  `verification`, `sidebarTitle`, `icon`, `aliases`, `related`, `canonical`,
  `metadata`, `structuredData`, `review_interval_days` and `boost` — are
  parsed into a normalized shape (with bounded, line-numbered parse errors)
  and flow into the manifest, page payloads and the search index. Invalid
  values fall back safely (unknown status → draft, invalid type → empty,
  boost clamped to 0.5–3.0). The SPA renders page descriptions,
  verification badges (Verified / Expired / Outdated / Not verified),
  reading time, sidebar titles and icons.
- **Read-access visibility (`class-nvoos-docs-hub-visibility.php`).** Per-page
  `audience` groups, draft status, `hidden`/`noindex`, `searchable:false` and
  `.context` files are enforced on `/manifest`, `/pages/{slug}`, `/search` and
  the sitemap. Cache variants are keyed by user-visibility signature
  (`public`, `auth`, `g:<hash>`), public responses stay cacheable and
  authenticated responses send `private, no-store` with `ETag`.
- **Content quality linter (`class-nvoos-docs-hub-lint.php`).** Rules cover
  frontmatter parse errors, missing title/description, invalid type/status,
  duplicate titles, multiple H1s, heading skips, unlabeled code fences, image
  alt text, broken anchors, expired verification, missing owner, stale pages
  and overly long pages. Surfaces via `wp nvoos-docs lint [--format=json]
  [--strict]`, admin-only `GET /wp-json/nvoos-docs/v1/lint` and a Content
  Quality card on the settings page (manifest `lint_summary`).
- **Viewport-locked app shell.** New `layout` (`locked` default, `bounded`,
  `auto`), `height` (bounded CSS length whitelist) and `fullscreen` (Focus
  mode toggle) shortcode and block attributes, plus the `layout_mode`
  setting. In `locked` the shell fills the viewport (minus the WordPress
  admin bar and `nvoos_docs_hub_layout_top_offset`), header/sidebar/content/
  TOC scroll independently with `overscroll-behavior: contain`, mobile uses
  `100dvh` + safe-area padding, and print resets to a flow layout.
  `layout="auto"` reproduces the 0.5.x sticky page-scrolling behaviour.
- **Localized SPA UI.** Every hardcoded UI string goes through a tiny `__()`
  helper backed by a PHP-built string map (`NVOOS_DOCS_HUB.strings`,
  filterable via `nvoos_docs_hub_ui_strings`) carried in both the localized
  global and the mount `data-config`. A Vitest guard fails if new hardcoded
  UI text is added to `src/**/*.tsx`.
- **Design-system token bridge.** Verified NV Design System custom properties
  (`--nds-color-accent`, `--nds-color-surface`, `--nds-color-border`,
  `--nds-color-text-primary`, `--nds-font-family`, `--nds-space-sm/md`,
  `--nds-transition-fast`, …) map into `--dh-*` tokens with the plugin
  palette as fallbacks. New `theme_source` setting (`auto`, `nds`, `plugin`)
  and `nvoos_docs_hub_theme_source` filter; the dark palette is untouched and
  keeps explicit literals.
- **Tests.** New PHPUnit suites `test-frontmatter.php`, `test-visibility.php`,
  `test-lint.php`, `test-search-index.php`; extended indexer, rebuild,
  REST/manifest and shortcode suites. New Vitest suites
  `metadata.test.tsx`, `i18n.test.tsx`, `layout.test.tsx`,
  `tokens.test.tsx`.
- **React loaded from WordPress.** The frontend bundle no longer inlines
  React/ReactDOM; the shortcode enqueues WordPress's registered `react` and
  `react-dom` script handles and the esbuild config maps those imports to the
  provided globals. This clears the Plugin Check `inlined_react_dom` error,
  keeps the SPA compatible with WordPress's React upgrades, and shrinks the
  gzipped bundle from ~215 KB to ~155 KB.

## 0.5.3 — 2026-10-09

- **Settings saves and plugin updates no longer wipe the docs index.**
  The save/update/activation flows previously deleted the live cache and
  relied on the async chunked rebuild to repopulate it. On standalone
  installs (base plugin not active) the rebuild advances only via WP-Cron
  loopbacks, so with `DISABLE_WP_CRON` or low traffic it stalled and the
  index stayed empty until a manual "Rebuild now". The live cache is now
  left in place — the rebuild builds into staging and atomically promotes
  over it on completion — so readers keep the previous index during the
  rebuild, and a stalled rebuild can no longer empty the docs. Saving
  settings now cancels any in-flight rebuild so the new settings take
  effect immediately.
- **Standalone + `DISABLE_WP_CRON` rebuilds now progress.** When the
  inline-async-tick kick is unavailable (base plugin inactive) and
  WP-Cron is disabled, `enqueue()` registers a bounded shutdown tick so
  every settings save or admin visit advances the chunked rebuild instead
  of stalling silently.

## 0.5.2 — 2026-10-08

NV oOS Complete checkout upsell — the optional, opt-in purchase flow for
the full NV oOS bundle, ported from the Content Graph plugin's commerce
stack.

- **Settings-page upsell card.** After the settings form's Save button,
an "Unlock AI-powered features" card offers the NV oOS Complete bundle
(rendered only while the bundle is not active). "Get NV oOS Complete"
opens an in-dashboard Stripe checkout modal; "Learn more" links to the
public repository. No site-wide notices, no pop-ups — checkout opens only
on click.
- **Checkout service integration.** New `includes/checkout/` classes
(config, vendor HTTP client, license store, installer, REST controller)
proxy the vendor checkout API at `nvdigitalsolutions.com/wp-json/nvoos-checkout/v1/`
— the plugin never touches Stripe keys. New admin-only routes under
`/wp-json/nvoos-docs/v1/payments/`: `session`, `verify`, `health`, with
per-user rate limiting and an already-licensed short-circuit so a second
charge is impossible from the purchase screen.
- **Purchase fulfillment.** After payment the license key is recorded in
an autoload-free option and the Complete bundle is offered for automatic
install via the WordPress upgrader; the signed download URL is always
surfaced for manual installation. The installer refuses when another copy
of NV oOS already exists on the site (duplicate constants/classes would
fatal).
- **New assets.** `assets/admin/docs-hub-checkout.js` (purchase modal,
Stripe.js loaded on demand) and `assets/admin/docs-hub-checkout.css`,
ported from the Content Graph commerce assets with the `nvoos-dh-*` class
prefix.
- **New filters.** `nvoos_docs_hub_checkout_vendor_api_url`,
`nvoos_docs_hub_checkout_price_cents`, `nvoos_docs_hub_checkout_addon_version`,
`nvoos_docs_hub_checkout_zip_url`, `nvoos_docs_hub_checkout_base_version_url`,
`nvoos_docs_hub_checkout_fallback_url`, `nvoos_docs_hub_checkout_terms_url`,
`nvoos_docs_hub_checkout_refund_policy_url`,
`nvoos_docs_hub_checkout_roadmap_url`, `nvoos_docs_hub_checkout_changelog_url`,
`nvoos_docs_hub_checkout_support_email`,
`nvoos_docs_hub_checkout_eu_countries`,
`nvoos_docs_hub_checkout_skip_base_plugin_detection`. New action:
`nvoos_docs_hub_checkout_purchase_recorded`.
- **readme.txt** now discloses the optional checkout service under
`== External Services ==` (servers contacted, data sent, consent flow) for
the WordPress.org review team.

## 0.5.1 — 2026-09-24

WordPress.org review response pass (sixth round) — uploads folder naming
and remote-service clarification.

- **Uploads content folder renamed to the plugin slug.** The default local
  source moved from `wp-content/uploads/docs/` (a generic folder name) to
  `wp-content/uploads/nvoos-docs-hub/content/`, nested inside the plugin's
  slug-named uploads directory, resolved at runtime via `wp_upload_dir()`.
  All settings UI strings and help text now show the live path instead of
  a hard-coded literal.
- **Automatic one-time migration.** On activation (and once per site on the
  first admin visit, for upgrades that skip the activation hook) any
  pre-0.5.1 `uploads/docs` content is moved into the new folder.
  Best-effort and non-destructive: conflicting files are left in place,
  symlinks are never followed, and the legacy folder is removed only when
  it ends up empty.
- **Remote import service (review item).** No code change was needed for
  the remote-call finding — the GitHub import is the plugin's opt-in
  documentation-import service, disclosed under `== External Services ==`
  in readme.txt: servers called (`api.github.com`,
  `raw.githubusercontent.com`), no account required, server-side only,
  admin-triggered. All plugin assets are bundled locally; nothing is
  loaded from a remote server.

## 0.5.0 — 2026-09-22

WordPress.org review response pass (fifth round) — local-first rework.

- **New default local source: `wp-content/uploads/docs/`.** Fresh installs
  now publish Markdown/`.txt` files dropped into the uploads folder — no
  configuration and zero remote calls. The folder is created on activation
  with a blank `index.html` guard.
- **Remote import is now explicit opt-in.** New `enable_remote_repos`
  setting, **off by default**. Fetching requires the toggle plus a
  configured repository plus a rebuild trigger (three deliberate admin
  actions). The scanner and the admin file-picker REST endpoint both gate
  server-side on the toggle.
- **Migration:** installs created before 0.5.0 that already have remote
  repos configured (or `remote` in their saved sources) keep the toggle ON
  automatically — their import behavior is unchanged by the upgrade.
- The toggle stays in sync with the `remote` source key on every settings
  save so the two signals can never diverge.
- Admin UI: the repo rows hide until the toggle is enabled, the uploads
  folder path is shown on the settings page, and the first-run /
  legacy-source notices now point at the uploads folder.
- `uploads` source added to the indexer priority table (local uploaded
  docs outrank remote on slug collisions); `enable_remote_repos` changes
  trigger an index rebuild.
- Security hardening: the local-source scanner resolves symlinks before its
  containment check, so a symlinked subfolder inside a scanned docs folder
  cannot leak files from outside that folder.

## 0.4.8 — 2026-09-22

WordPress.org review response pass (fourth round).

- The reviewer flagged the GitHub import fetcher under "calling files
  remotely". The import is the plugin's core service (the same category as
  Akismet's spam API or a feed importer): server-side, HTTPS-only,
  restricted to `api.github.com` and `raw.githubusercontent.com`, and it
  makes zero requests unless the administrator configures a repository and
  triggers a rebuild. No fetch code path changed — the readme Description
  now explains the service, the servers contacted, and that no account is
  required, and the fetcher's host allowlist and URL builder now reference
  the External Services disclosure in-code.

## 0.4.7 — 2026-09-17

WordPress.org review response pass (third round).

- Removed the `Tested up to` plugin header from `nvoos-docs-hub.php` —
  WordPress.org declares it only in `readme.txt`; declaring it in both
  places can surface the wrong compatibility version.
- The daily rebuild cron is now scheduled on `init` instead of
  `plugins_loaded`. `wp_schedule_event()` consults `wp_get_schedules()`,
  which applies the `cron_schedules` filter — plugins such as WooCommerce
  register translated schedule names there, so scheduling before `init`
  triggered WordPress 6.7+'s "translation loading triggered too early"
  notice on activation/dashboard loads.
- Rebuild cron events (daily + pending chunked ticks) are now cleared on
  plugin deactivation via `register_deactivation_hook`.
- Deactivating Docs Hub itself no longer enqueues an async rebuild that
  could never run (the tick callbacks no longer exist while inactive); the
  cache is still cleared so re-activation starts from a fresh index.
- The readme now discloses the bundled third-party libraries and their
  licenses (all MIT/ISC/Apache-2.0/BSD-3-Clause) and lists every automatic
  rebuild trigger in the External Services section.
- The full test suite was validated against a real WordPress 7.1.1 core.
  `Tested up to` stays at `7.1` (major.minor) — PCP rejects patch-level
  values with `invalid_tested_upto_minor` when they match the latest stable.

## 0.4.6 — 2026-09-13

Packaging-only release — no functional changes.

- Bundled the GPLv3 license file (`LICENSE`) at the plugin root so the
  distribution ZIP carries the license text alongside the plugin code.

## 0.4.5 — 2026-09-12

### Security

- **A symlinked cache directory can no longer redirect deletion.** The
  uninstall helper checks `is_link()` on the top-level cache directory
  before recursing and removes only the link when it is one, so the
  external target is never touched. `NV_oOS_Docs_Hub_Cache` gained the
  same guard in `rm_rf()`, and `get_live_dir()` replaces a symlinked cache
  directory with a real one before writing cache files.

### Changed

- readme `External Services` rewritten to describe the
  documentation-import service, the exact servers contacted, and that no
  account is required for public repositories (an optional GitHub token
  only raises API rate limits).

## 0.4.4 — 2026-09-12

WordPress.org review response pass. Security and guideline-compliance
fixes; no functional changes for existing installations.

### Security
- **Context-source content no longer leaks through search.** `GET /search`
  filters search-index entries with `source = "context"` for users without
  `manage_options`, mirroring the existing manifest/page filtering —
  protected `.context/` excerpts are no longer disclosed to guests.
- **Context slugs no longer leak through the sitemap.** The WordPress
  sitemap provider skips context-source pages, keeping admin-only slugs out
  of the public sitemap index.
- **Staging rebuilds are fully transient-isolated.** `get_page()`/
  `set_page()` previously read/wrote the live page transient even in staging
  mode, so a staged rebuild could serve (or populate) live cache data before
  promotion. Both methods now honour the staging toggle like the
  manifest/search-index methods.
- **Page transients can no longer outlive the cache.** `promote_staging()`
  invalidates the md5-keyed page transients for every slug touched by the
  swap (including best-effort orphan slugs), and `clear()` / the uninstaller
  now wildcard-clean page transients — cleared or deleted pages can never be
  served from the transient fast-path until their TTL expires.
- **GitHub tokens no longer localized into the page DOM.** The settings-page
  script config previously received the full settings blob including
  `remote_repos[].token` via `wp_localize_script` (the JS stripped them only
  at export time). Tokens are now removed server-side before localization;
  the export flow is unaffected.
- **Recursive cache deletion is symlink-safe.** `Cache::rm_rf()` and the
  uninstall helper check `is_link()` before recursing and verify that every
  resolved path stays inside the plugin cache directory, so a symlinked
  sub-directory can no longer redirect deletion outside the cache tree.

### Changed
- **Admin notice scoped (Guideline 11).** The “NV oOS base plugin is not
  active” notice now renders only on the Docs Hub settings screen instead of
  every admin page.
- **`load_plugin_textdomain()` removed.** WordPress 4.6+ (and wp.org
  hosting) loads translations automatically from the header `Text Domain` /
  `Domain Path`; the manual call was redundant.
- **Readme documents the source and build.** New `== Source Code ==`
  section links the public repository
  (https://github.com/nvdigitalsolutions/nvoos-docs-hub) and the esbuild
  steps that regenerate `assets/dist/docs-hub.js`; `Contributors` now lists
  the author's WordPress.org username `vsamtani`.

### Build
- `esbuild.config.js` prepends a banner to `assets/dist/docs-hub.js` and
  `assets/dist/docs-hub.css` recording the source location, build command,
  and license, so the minified bundles are self-describing (wp.org
  Guideline 4).

## 0.4.3 — 2026-09-07

WordPress.org submission preparation pass. No runtime behavior changes for
existing installations.

### Changed
- **Settings page ships no inline `<script>` blocks.** The rebuild panel,
  dirty-state tracking, broken-link fix buttons, and JSON export/import
  scripts moved from inline echoes in `render_page()` to the static
  `assets/admin/settings-page.js` asset (enqueued + localized on the
  settings page only), following the wp.org review feedback pattern applied
  to the base plugin. Side fix: dirty-state tracking now actually binds —
  the old inline block executed before the `options.php` form existed in
  the DOM and silently no-oped.
- **Text-domain consistency.** The cron-status job-source string now uses
  the plugin's own `nvoos-docs-hub` text domain (was `mcp-ai-wpoos`), so it
  translates in standalone installs.
- **Readme tags trimmed** to directory-standard tags (`documentation`,
  `markdown`, `github`).

### Added
- **`== External Services ==` readme section** disclosing the two GitHub
  hosts the plugin contacts (`api.github.com`, `raw.githubusercontent.com`)
  with Terms-of-Service and Privacy links.
- **Translation template** `languages/nvoos-docs-hub.pot` generated from
  the plugin's translatable strings (WP-CLI `i18n make-pot`).

### Build & CI
- Distribution ZIPs (bin script + CI assemble step) now exclude dev-only
  paths: `vendor/`, `composer.json`, `composer.lock`, `docs/`,
  `.wordpress-org/`, and `.distignore` — previous builds could bundle the
  dev autoload (PHPUnit) with the plugin.
- New `plugin-check` job in `build-spa-addons.yml` runs the official
  `wp plugin check` against the built docs-hub ZIP; ERROR-severity findings
  fail the job (mirrors the base plugin's gate).

## 0.4.2 — 2026-09-03

### Fixed
- **Clicking internal links on local pages left the SPA.** ContentArea only resolved same-repo GitHub links to `#/slug` hash routes on remote-sourced pages. On local pages (base/addons/root sources) every `[text](other.md)` link rendered as a plain relative href, so clicking it navigated the browser away from the docs browser (usually to a 404). The SPA now resolves internal `.md` links against the page's `relative_path` and the manifest slug set, rewriting them to `#/slug` routes (heading anchors preserved via `#/slug#anchor`), and scrolls to the anchor after cross-page navigation.
- **TOC anchors silently did nothing on many pages.** The server-side heading anchors were generated with a bespoke slugifier that disagreed with github-slugger (rehype-slug) on underscores, hyphen runs and duplicate headings — so clicking a "On this page" link found no matching element id. `slugify_heading()` now mirrors github-slugger exactly (lowercase, keep `_`/`-`, spaces → hyphens without collapsing, `-1`/`-2` duplicate suffixes) and slugs the *rendered* text (inline Markdown stripped) instead of the raw line. Verified: 0 mismatches across ~63,000 headings in the full local index.
- **"Accept fix" wrote links that were still broken.** `suggest_fix()` returned slug-derived targets (e.g. `features/foo.md`) without accounting for the source page's directory, so ~87% of accepted fixes produced a path that still didn't resolve. Suggestions now compute the target relative to the source file's directory (preserving on-disk filename case), so the rewritten link resolves.
- **The fixer rejected every `../` link.** The old guard blocked *any* target containing `..`, which is exactly the shape of most genuinely-broken links (`../../moved.md`). It now validates target shape (no schemes, absolute paths, backslashes or null bytes) and containment-checks the *resolved* destination against the plugin/content roots (filterable via `nvoos_docs_hub_fixer_allowed_roots`).
- **"Accept All Suggestions → Fixed 0 link(s). 28 skipped" with no explanation.** Three changes:
  1. Broken-link entries now carry `slug` and `source_type`; the REST fixer resolves the source file by slug (relative paths like `README.md` exist in many addons, so relative-path matching could edit the wrong file).
  2. Remote-sourced rows no longer show an "Accept fix" button (remote repos are read-only); they display "Remote source — fix in the source repository" instead.
  3. The settings table now shows the server-provided reason next to each skipped row and reports error counts in the status line.
- **`wp nvoos-docs sync` / `POST /rebuild?sync=1` reported success when nothing was persisted.** The sync path ignored `promote_staging()`'s result, so an unwritable uploads directory produced "Rebuilt in 0ms. Pages: N" while the cache stayed empty. It now throws and surfaces "Atomic swap failed: staging cache empty or unwritable."
- **Unreachable 404 route.** `App.tsx` declared a `path="*"` fallback after `path="/*"`, which already matches everything; the dead route is removed (DocPage renders NotFound itself).

### Tests
- New `tests/test-link-fixer.php`: parent-relative fixes inside allowed roots, rejection of escapes/absolute targets, remote-source skips, end-to-end apply, and slug-vs-relative-path resolution ambiguity.
- New indexer cases: github-slugger anchor parity (underscores, hyphen runs, duplicate suffixes, link/bold headings), relative suggestion targets, remote slug-based targets, and `slug`/`source_type` on broken-link entries.
- New vitest cases for ContentArea local link resolution (hash-route rewrite, fragment preservation, parent-relative resolution, unindexed/absolute passthrough).
- Repaired `test-shortcode.php` drift (`init()` → `register()`, script-queue leak between tests).
- Made the suite runnable standalone and in a single PHPUnit invocation:
  - `test-rebuild-chunked.php` now pins local sources and bounds rebuilds via `nvoos_docs_hub_max_files_total` (previously failed with zero pages on a fresh test DB and left the exclusion test with no assertions); the sync rebuild path now honours that filter too.
  - `test-rest-manifest.php` now loads the rebuild job/pipeline classes it exercises.
  - `test-remote-tree-endpoint.php` loads `NV_oOS_Docs_Hub_Remote_Repo` at file scope (its stub class extends it, so `setUp()` was too late).
  - `test-fnmatch-polyfill.php` is a standalone script that used to `exit()` mid-run when PHPUnit discovered it — it now no-ops under PHPUnit.
  - Search REST responses always include the `query` key, even when the index is empty.

## 0.4.1 — 2026-08-19

### Fixed
- **Rebuild not persisted after a plugin update.** The NV oOS base plugin's built-in updater replaces plugin files in place and never fires `upgrader_process_complete`, so the Docs Hub cache was never invalidated after an update — the index kept showing stale pages and a stale broken-link list. Three changes close the gap:
  1. The base plugin updater now fires a new `wp_mcp_ai_plugin_updated` action after every successful in-place update (core, Pro addon, and base→complete flows).
  2. The Docs Hub reacts to that action — and to NV-oOS plugin activation/deactivation — by clearing the cache **and enqueueing an async rebuild** (previously it only cleared, and only a later admin manifest request would re-enqueue). The cached remote file content is preserved during these rebuilds so a plugin update does not re-fetch every Markdown file from GitHub.
  3. A new `admin_init` guard compares the manifest's stored addon/base versions (`version`, new `base_version` field) with the installed versions and rebuilds on the first admin visit if they differ, covering any update path that skipped the hooks (manual file replacement, restores, etc.).
- **Broken links never showed suggestions.** The manifest predating the suggestion engine could not be regenerated because of the stale-rebuild bug above. The detection engine itself was also hardened so a rebuild actually produces useful results:
  - `detect_broken_links()` now resolves relative links against the indexed slug map before falling back to `realpath()`. Remote sources cache files under flat content-hash names, so the filesystem check flagged every repo-relative link as broken even when the target page existed — the primary cause of "626 broken links" on a small remote-only index.
  - `suggest_fix()` fuzzy matching is now case-insensitive and compares both the bare filename stem and the full normalized target path against full slugs and slug basenames, so files moved between directories (e.g. `features/pro-toolkit-optimization.md` → root) produce suggestions.
  - Suggestion confidence is clamped to [0.3, 1.0]; exact basename matches previously produced values above 1.0.

### Changed
- Plugin update/activation cache invalidation is now scoped to NV-oOS-related plugins (`mcp-ai-wpoos*`, `nvoos-docs-hub`) instead of firing for every plugin on the site.

### Tests
- New `test-rebuild-job.php` covers plugin-update scoping, cache clear + rebuild enqueueing on NV-oOS plugin events, the `wp_mcp_ai_plugin_updated` notice path, and the `admin_init` version-mismatch guard.
- New `test-indexer.php` cases cover slug-map link resolution (remote flat-cache layout), `../` parent-segment resolution, moved-file suggestions, and confidence clamping / case-insensitive matching.

## 0.4.0 — 2026-05-18

### Fixed
- **`Unexpected token '<', "<!DOCTYPE..."` error when opening docs pages.** Page-caching plugins (WP Rocket, W3 Total Cache, WP Super Cache, etc.) sometimes serve a cached HTML page in response to REST API requests, producing a 200 OK with an HTML body. `apiFetchPublic` and `apiFetchAuthed` previously called `res.json()` unconditionally once `res.ok` was true, so a cached HTML body caused the raw `SyntaxError: Unexpected token '<', "<!DOCTYPE..."` to surface — either in the "Could not load documentation" error banner (manifest fetch) or silently masked as a "404 Page Not Found" in `DocPage` (page fetch). Two changes close this gap:
  1. Both fetch helpers now send `Accept: application/json` so CDNs and caching layers know to vary on content type (and typically skip their HTML cache for API requests).
  2. Both fetch helpers now inspect the `Content-Type` response header before calling `res.json()`. When the content type is not `application/json` they throw a human-readable error: *"The REST API returned a non-JSON response … This is usually caused by a page-caching plugin … Please exclude REST API paths (/wp-json/) from caching."*
- **Non-404 page-load failures shown as "404 Page Not Found".** `DocPage` now tracks a separate `pageError` state. A genuine REST 404 still shows the "404 Page Not Found" component (with the slug displayed). Any other error (non-JSON response, network failure, etc.) now renders a "Could not load page" error block with the full diagnostic message instead of the misleading 404 heading.

## 0.3.9 — 2026-05-08

### Fixed
- **Fatal error registering the WP sitemap provider.** `nvoos_docs_hub_register_sitemap_provider()` was hooked into `wp_sitemaps_add_provider`, whose first argument is the provider being registered (e.g. `WP_Sitemaps_Posts`) — not the sitemap registry. Calling `add_provider()` on that object produced `Fatal error: Uncaught Error: Call to undefined method WP_Sitemaps_Posts::add_provider()` during `wp-settings.php` boot, taking the whole site down. The hook is now `wp_sitemaps_init`, which passes the `WP_Sitemaps` server instance, and the provider is registered against `$wp_sitemaps->registry` with an explicit `'nvoos-docs'` name as required by `WP_Sitemaps_Registry::add_provider()`.

## 0.3.8 — 2026-05-08

### Added
- **Syntax highlighting (§5).** Code blocks are now token-coloured by [`rehype-highlight`](https://github.com/rehypejs/rehype-highlight) (using `lowlight` / `highlight.js`). A scoped GitHub-inspired CSS theme ships inside `docs-hub.css` — both light and dark variants — so the colours stay inside the SPA root and cannot bleed into the host WordPress page. The `CodeBlock` component now accepts pre-tokenised React nodes from rehype while still correctly stringifying the raw code for the copy-to-clipboard button.
- **Last-modified date (§5).** `DocPage` now renders a `<footer>` bar below the prev/next navigation. When `page.last_modified` is present, it shows a human-readable, locale-aware date (e.g. "Last updated: May 8, 2026") in a `<time>` element with an ISO-8601 `dateTime` attribute.
- **Edit on GitHub (§5).** The same footer bar shows a ✏ "Edit on GitHub" link when a URL can be derived:
  - Remote pages: `page.remote_url` is already the GitHub blob URL → used directly.
  - Local pages: the admin-configured "Edit on GitHub base URL" setting (`github_repo_url`) is combined with `page.relative_path` (new field added to the page payload by the indexer).
  The base URL is now also passed to the SPA via `NVOOS_DOCS_HUB.githubRepoUrl` in `wp_localize_script`.
- **`relative_path` in page payload.** The indexer now includes `relative_path` (e.g. `docs/getting-started.md`) in the serialised page payload so the SPA can construct the edit-on-GitHub URL for locally-sourced pages.
- **`assets/admin/repo-picker.js` — inline script extracted (§7).** The 220-line inline `<script>` block that powered the remote-repo "add row / browse / tree picker" on the settings page has been extracted to a proper static asset at `assets/admin/repo-picker.js`. It is registered and enqueued via `wp_enqueue_script` + `wp_localize_script` (config object: `window.NVOOS_DH_REPO_PICKER`), making it inspectable, cacheable, and verifiable with a CSP `script-src` allowlist. The translatable strings are now also available to WP-CLI's `wp i18n make-pot` extractor.
- **WordPress Sitemap integration (§8).** A new `NV_oOS_Docs_Hub_Sitemap_Provider` class extends `WP_Sitemaps_Provider` (WordPress 5.5+) to include all indexed documentation pages in the site's auto-generated sitemap under `/wp-sitemap-nvoos-docs-*.xml`. Each entry carries a `<lastmod>` timestamp when available. The provider respects the existing "enabled" toggle and can be fully disabled via the new `nvoos_docs_hub_sitemap_enabled` filter.
- **Bundle-size CI guardrail for docs-hub (§7).** `docs-hub` is now included in `.github/workflows/spa-bundle-size.yml` (limit 250 KB gzip, current size ≈ 204 KB) so accidental dependency bloat is caught in CI.

### Changed
- `NV_oOS_Docs_Hub_Settings::init()` now registers an `admin_enqueue_scripts` hook (`enqueue_admin_assets`) that conditionally loads `nvoos-dh-repo-picker` only on the Docs Hub settings page.

### Internal
- `NV_oOS_Docs_Hub_Sitemap_Provider` caches the docs-page URL scan result in a one-hour transient (`nvoos_docs_hub_sitemap_page_url`) to avoid scanning all published pages on every sitemap request.

## 0.3.7 — 2026-05-08

### Added
- **A11y root attributes (§K).** The shortcode and block now render the SPA mount as `<div role="application" aria-label="Documentation browser" …>`, so screen readers and a11y test runners (axe, Lighthouse) can describe the region before React hydrates. The same attributes are kept on the React-side wrapper so they persist after mount.
- **Skip-link to main content.** `<a class="dh-skip-link" href="#nvoos-dh-main">Skip to main content</a>` is rendered as the first focusable child of the SPA. It is visually hidden until focused (Tab) and pops into the top-left as a high-contrast pill, letting keyboard users bypass the sidebar to land on the article body. `DocPage` and `NotFound` now wrap the content cell in `<main id="nvoos-dh-main" tabIndex="-1">` so the skip-link target is a true landmark.
- **`prefers-reduced-motion` support (WCAG 2.1 SC 2.3.3).** `assets/dist/docs-hub.css` now ships an `@media (prefers-reduced-motion: reduce)` block that neutralises animations / transitions inside the SPA root and renders the loading spinner as a static disc.
- **RTL mirror.** PHP detects `is_rtl()` and adds a `nvoos-docs-hub-rtl` class to the SPA root so Hebrew / Arabic / Persian sites mirror the three-column layout (sidebar borders flip; grid direction follows automatically). `NVOOS_DOCS_HUB.isRtl` is also localized for any future React-side branching.

### Changed
- **`wp_localize_script` and asset registration are now deduped (§F).** Multiple `[nvoos_docs]` shortcodes / blocks on the same page used to re-register the bundle and re-emit identical inline `<script>NVOOS_DOCS_HUB = {…}` tags on every render. The new `NV_oOS_Docs_Hub_Shortcode::localize_once()` runs at most once per page-load, and `enqueue_assets()` short-circuits its `wp_register_*` calls after the first invocation. Each instance still gets a unique `id="nvoos-docs-hub-root-N"` so future per-instance config (when we move it server-side) won't collide.

## 0.3.6 — 2026-05-08

### Fixed
- **Critical error on Settings → NV oOS Docs Hub.** A malformed `remote_repos` row (string / null / scalar) saved by a partial migration would fatal the settings page on PHP 7.4 once the renderer hit `is_array($r['selected_paths'])`. `NV_oOS_Docs_Hub_Plugin::get_settings()` now coerces `remote_repos` to a list of array rows at the source, and `render_remote_repos()` defensively falls back to defaults (with a clear inline notice) for any row that survives as non-array — matching the §A hardening from the docs-hub review.
- **REST `remote_tree` index bounds-check.** `index` is now validated against `count($repos)` and the row's array shape before its persisted token is reused, so a tampered request can't reach into an unrelated array key.

### Added
- **Force-refresh now clears the per-file content cache.** When the admin "Refresh" button calls `/remote/tree?force=true`, the matching files in `wp-content/uploads/nvoos-docs-hub/remote/` are deleted for the resolved ref so the next "Rebuild Documentation Index" re-fetches fresh blob content. New public method `NV_oOS_Docs_Hub_Remote_Repo::clear_local_cache_for_files()`.
- **Defensive `coerce_path_list()`** helper on the settings class so a stored path list that arrived as a flat string round-trips correctly through the textarea.

### Changed
- **SSRF helper now resolves IPv4 + IPv6.** `safe_get()` previously called `gethostbyname()` which is A-record only and silently failed on AAAA-only hosts. The new `resolve_public_ip()` helper queries `dns_get_record($host, DNS_A | DNS_AAAA)`, validates *every* candidate against `FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE` (defence in depth against rebinding tricks where one record is public and another is private), prefers IPv4, and pins the chosen IP via `CURLOPT_RESOLVE` (with the bracket syntax IPv6 needs). Falls back to `gethostbyname()` when `dns_get_record()` is unavailable.

### Documentation
- This CHANGELOG entry catches up the v0.3.3 → v0.3.5 gap implicitly: those tags shipped no user-facing changes beyond the v0.3.2 PHPCS pass and version-string churn. v0.3.6 is the first substantive release after v0.3.2.

### Tests
- New `test-remote-repos-defensive.php` covers the §A regression (settings render does not fatal on a malformed row, and `get_settings()` filters non-array rows out).
- New `test-remote-tree-force-clears-cache.php` covers the `force=true` per-file cache invalidation.
- New `test-remote-repo-ssrf.php` covers AAAA / mixed-record rejection in `resolve_public_ip()`.

## 0.3.2 — 2026-05-07

### Fixed
- **PHPCS lint compliance.** Resolved 96 errors / 38 warnings flagged on the v0.3.0/0.3.1 changes: associative-array spacing, missing function/class docblocks in the new test files, inline-comment punctuation, parameter-comment full stops, blank-line-after-class-comment, and a Yoda-condition violation in `Remote_Repo::fetch_tree()`'s SHA lookup. Auto-fixable issues fixed via `phpcbf`; remaining ones fixed by hand. Pre-existing `NV_oOS_*` class-name warnings (intentional addon-wide convention) are left untouched.

## 0.3.1 — 2026-05-07

### Fixed
- **Rebuild Documentation Index → 404.** The admin rebuild panel was building its REST URL from the literal string `nvoos-docs-hub/v1`, but the actual REST namespace is `nvoos-docs/v1`. Switched to `NV_oOS_Docs_Hub_REST::NAMESPACE` so all four rebuild routes (`/rebuild`, `/rebuild/status`, `/rebuild/cancel`, `/rebuild/resume`) resolve correctly.

### Changed
- **Remote Repositories section** now shows a highlighted call-out explaining the "Browse files in repo…" picker and the "Selected files / folders only" mode, so the per-file selection workflow is discoverable on first visit.

## 0.3.0 — 2026-05-07

### Changed
- **Default to remote-first.** Fresh installs now ship with `sources = ['remote']`. Local filesystem sources (`base`, `addons`, `root`, `context`) remain available but are off by default. Existing installs are not migrated — saved settings are preserved.
- Settings UI now groups local filesystem sources under a collapsed **"Advanced — local filesystem (legacy)"** section.

### Added
- **Lookup-and-select tree picker** for remote repositories. Each configured repo gets a "Browse files in repo…" button that calls a new admin REST endpoint and renders the `.md` / `.txt` file tree as a checkbox list.
- New per-repo **`selection_mode`** field with three values:
  - `all` — index every Markdown / `.txt` file (default; back-compat).
  - `prefix` — restrict to the existing `path` prefix.
  - `selected` — index only the explicit list configured via the picker.
- New per-repo **`selected_paths`** and **`excluded_paths`** lists. Trailing `/` denotes a directory (recursive). `excluded_paths` is always honoured, useful with `all` mode.
- New REST endpoint `GET /wp-json/nvoos-docs/v1/remote/tree` (admin-only). Cached for 10 minutes per `owner/repo/ref/path`.
- New `NV_oOS_Docs_Hub_Remote_Repo::fetch_tree_for_admin()` public helper.
- First-run admin notice on the settings page.
- One-time, dismissible notice for installs running all three legacy sources (`base` + `addons` + `root`) with zero remote repos configured.

### Documentation
- New `docs/remote-repos.md` describing the picker workflow.

### Out of scope (follow-ups)
- GitLab / Bitbucket / arbitrary Git hosts (current SSRF allowlist is GitHub-only).
- Background pre-fetch of the tree on save.
