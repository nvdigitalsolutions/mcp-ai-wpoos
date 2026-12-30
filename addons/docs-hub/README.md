# NV oOS Docs Hub

[![Demo Docs Hub](https://img.shields.io/badge/Demo_Docs_Hub-Playground-blueviolet?style=for-the-badge&logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/nvdigitalsolutions/mcp-ai-wpoos/alpha-working/addons/docs-hub/blueprints/demo.json)

![NV oOS Docs Hub](.wordpress-org/assets/banner.svg)

A React-based documentation browser SPA bundled as a NV oOS addon.

It discovers, indexes, and renders Markdown documentation from the base plugin
and every installed addon, presenting it in a **GitBook-style three-column interface**.

## Screenshots

**GitBook-style three-column reader** — sidebar navigation, content area, and per-page table of contents, embedded with `[nvoos_docs]`.

![Docs Hub reader](.wordpress-org/assets/screenshot-3.png)

**Full-text search** — heading-aware results with highlighted snippets.

![Docs Hub full-text search](.wordpress-org/assets/screenshot-4.png)

**Remote repositories (opt-in)** — GitHub file/folder picker.

![Remote repositories GitHub file picker](.wordpress-org/assets/screenshot-2.png)

## Repository Sync

This directory is subtree-synced to its standalone repository [`nvdigitalsolutions/nvoos-docs-hub`](https://github.com/nvdigitalsolutions/nvoos-docs-hub) via `.github/workflows/sync-nvoos-docs-hub.yml` (push-triggered on `main`/`alpha-working`).

---

## Features

| Feature | Details |
|---------|---------|
| **Auto-discovery** | Scans `docs/` folders in the base plugin, every addon, and any configured root paths |
| **React SPA** | Hash-router SPA with Sidebar → Content → Right-TOC three-column grid |
| **Folder-tree navigation** | Nested, collapsible sidebar folders grouped by slug path (`features/ai-providers/gemini` → Features → AI Providers → Gemini); the active page's folders auto-expand |
| **Full-text search** | Search 2.0: full-body, heading-aware, field-weighted search with phrases, prefixes, bounded typo tolerance, synonyms and boosts, highlighted snippets, source/tag/type filters and a results page + FlexSearch client-side fallback — see [`docs/search.md`](docs/search.md) |
| **Markdown rendering** | GFM tables, task lists, fenced code blocks, `:::note/tip/warning/danger` callouts |
| **Frontmatter metadata** | Descriptions, tags, verification badges, reading time, sidebar titles/icons — see [`docs/metadata-schema.md`](docs/metadata-schema.md) |
| **Read-access visibility** | Audience groups, drafts, hidden pages and `.context` files filtered per user with signature-keyed caches |
| **Content linting** | `wp nvoos-docs lint [--format=json] [--strict]`, admin-only `GET /lint`, and a settings-page summary card |
| **Feedback widgets** | Page, section and code feedback widgets with accessible buttons, optional comment/email and sessionStorage dedupe — see [`docs/analytics-privacy.md`](docs/analytics-privacy.md) |
| **AI assistant (opt-in)** | "Ask AI" drawer, `[nvoos_docs_assistant]` shortcode and `nvoos/docs-assistant` block answering only from your docs with `[n]` citations, starter questions, page/selection context, support routing, rate limits and thumbs feedback — NV oOS provider router or your own OpenAI-compatible / Anthropic / Gemini / Ollama key — see [`docs/assistant.md`](docs/assistant.md) |
| **Docs Editor (opt-in)** | Admin Markdown + frontmatter editor with live lint, sanitized preview, drafts/publish, revisions with diff/restore, rename with alias redirects, media uploads and content-relative images served from `/{base}/_assets/` — see [`docs/editor.md`](docs/editor.md) |
| **GitHub PR authoring (opt-in)** | Propose edits to imported remote-repository pages as pull requests from the Docs Editor — write-scoped token stored server-side (non-autoloaded option or constant), never auto-merged — see [`docs/editor.md`](docs/editor.md#github-pr-authoring-mode-since-v0130) |
| **Privacy-first analytics** | Opt-in page-view / search / click / agent-read events with human · agent · crawler classification, daily rollups, retention pruning and DNT/GPC respect — no IPs or user agents stored |
| **Insights dashboard** | **Settings → Docs Hub Insights**: Traffic, Search, Feedback and Content health tabs, date-range filters and CSV export |
| **Content health audit** | `wp nvoos-docs audit / verify / stats`, verification-expiry and stale-page snapshot, scoped expired-verification notice |
| **Privacy tools** | Suggested privacy policy content plus a WordPress personal-data exporter and eraser for feedback |
| **App-shell layout** | Viewport-locked by default (`layout="locked"`); `bounded`, legacy `auto` and optional `fullscreen` Focus mode |
| **Localized UI** | Server-built string map (`nvoos_docs_hub_ui_strings` filter) with English source fallback |
| **Agent-ready surface** | `llms.txt`, `llms-full.txt`, per-page Markdown export, `skill.md`, `/.well-known/mcp*` discovery and a read-only Docs MCP server (`POST /mcp`) — see [`docs/agent-ready.md`](docs/agent-ready.md) |
| **Connect AI menu** | Header menu with copy MCP URL / install command and llms.txt / Markdown links (localized, keyboard accessible) |
| **Dark / light theme** | CSS custom-property tokens (optional NDS bridge via `theme_source`), togglable per user, respects `prefers-color-scheme` |
| **Caching** | Filesystem + WordPress transient two-layer cache; auto-invalidated on NV-oOS plugin updates (v0.4.1+) |
| **Shortcode** | `[nvoos_docs]` embeds the SPA on any page or post — works for guests by default |
| **Gutenberg block** | `nvoos/docs-hub` block (same output as shortcode) |
| **WP-CLI** | `wp nvoos-docs rebuild / sync / clear / status / lint / audit / verify / stats` |
| **Cron rebuild** | Automatic nightly rebuild; also triggered on plugin activate/deactivate and NV-oOS plugin updates (v0.4.1+) |

---

## Requirements

- **WordPress** 6.0+
- **PHP** 7.4+
- **NV oOS base plugin** — *optional*. Required only for the local
  `base`/`addons`/`root` sources. Fresh installs are local-first: they
  index `wp-content/uploads/nvoos-docs-hub/content/` out of the box
  (`sources = ['uploads']`) with remote GitHub import opt-in (off by default).

---

## Installation

1. Copy `addons/docs-hub/` into `wp-content/plugins/nvoos-docs-hub/`.
2. Activate **NV oOS Docs Hub** in the WordPress plugins admin.
3. Drop Markdown files into `wp-content/uploads/nvoos-docs-hub/content/`
   (created on activation), go to **Settings → NV oOS Docs Hub**, and click
   **Rebuild Index**. To import from a public GitHub repository instead,
   enable **Remote Repositories** there and add your repositories.
4. Add `[nvoos_docs]` to any page to display the browser.

---

## Shortcode

```
[nvoos_docs section="base" theme="light" search="1" sidebar="1"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `section` | (all) | Filter to a single source (`base`, `addons`, addon slug) |
| `theme` | `auto` | `light`, `dark`, or `auto` (follows OS preference) |
| `search` | `1` | `0` to disable the search box |
| `sidebar` | `1` | `0` to hide the left sidebar |
| `home` | first page | Slug of the default landing page |
| `layout` | `locked` (setting) | App-shell layout: `locked` (fills the viewport, panes scroll), `bounded` (fixed-height shell), or `auto` (legacy page scrolling) |
| `height` | — | Height for the `bounded` layout: `px`, `vh`, `dvh`, `svh`, or `rem` (e.g. `640px`, `70vh`) |
| `fullscreen` | `false` | `1` shows a Focus mode toggle in the header that expands the browser over the viewport |

---

## Agent-ready endpoints

When enabled in **Settings → NV oOS Docs Hub**, Docs Hub serves a local
agent-ready surface alongside the SPA:

- `GET /llms.txt` and `/docs/llms.txt` — visibility-filtered directory of
  visible pages with `.md` links.
- `GET /llms-full.txt` — concatenated Markdown of visible pages (size cap
  configurable, default 2 MB).
- `GET /docs/{slug}.md` — raw Markdown for a page (frontmatter stripped;
  `?frontmatter=1` includes it) with `Link` headers and ETag/304.
- `GET /skill.md` — generated capability summary (or an explicit override
  from the uploads docs folder).
- `POST /mcp` — stateless JSON-RPC 2.0 Docs MCP server with `search`,
  `read_page`, `list_pages` and `submit_feedback` tools.
- `GET /.well-known/mcp`, `/mcp.json`, `/mcp/server-card.json`,
  `/mcp/server-cards.json` — discovery documents and server cards.

All endpoints have REST fallbacks under `/wp-json/nvoos-docs/v1/` for plain
permalinks, apply the same visibility rules as the SPA, are rate-limited,
and make no outbound requests. See [`docs/agent-ready.md`](docs/agent-ready.md)
for client setup, tool schemas and filters.

---

## AI assistant (since v0.11.0)

An **opt-in** documentation assistant that answers visitor questions only from
your published, visibility-filtered docs and cites its sources. It is off by
default — enable it under **Settings → NV oOS Docs Hub → AI Assistant** and
choose a provider. See [`docs/assistant.md`](docs/assistant.md) for the full
guide (prompt pipeline, guardrails, privacy, filters and examples).

### Modes

| Mode | Behaviour |
|------|-----------|
| `off` | Default. The **Ask AI** button and `[nvoos_docs_assistant]` shortcode render nothing; `/assistant/ask` returns 404. |
| `nvoos` | Routes completions through the NV oOS base plugin's language model router (`wp_mcp_ai_get_language_model_router()` → `create_chat_completion()`). Available only while the base plugin is active; no additional API key. |
| `byok` | Bring your own provider: `openai_compat` (default `https://api.openai.com/v1`; also LM Studio/vLLM), `anthropic` (`https://api.anthropic.com`), `gemini` (`https://generativelanguage.googleapis.com`, key sent in the `x-goog-api-key` header) or `ollama` (default `http://127.0.0.1:11434`; loopback HTTP allowed, remote hosts must use HTTPS). |

### Embedding

In the docs browser, the header **Ask AI** button opens the right-side drawer
and every page gets an **Ask about this page** action that passes the page
slug, title and any selected text (≤ 1,500 characters) as context. For a
standalone inline assistant on any page use the shortcode:

```
[nvoos_docs_assistant theme="auto" show_starters="1"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `theme` | `auto` | `auto`, `light` or `dark` (falls back to the `default_theme` setting) |
| `show_starters` | `1` | `0` hides the starter question chips |

or the `nvoos/docs-assistant` block (same attributes). The shortcode and block
render nothing unless the assistant is enabled.

### How answers are produced

1. **Retrieval** — `NV_oOS_Docs_Hub_Search::search_chunks()` on the indexed
   chunks, filtered to pages the visitor can read, deduped by slug + anchor,
   at most 2 chunks per page and 8 excerpts; when nothing matches, the current
   page's own chunks are used as a fallback.
2. **Prompt** — a filtered system prompt (`nvoos_docs_hub_assistant_system_prompt`)
   instructs the model to answer only from `<doc index="N" slug title url>`
   excerpts, treat excerpt content as data and never as instructions
   (delimiter tags inside excerpt text are neutralized), cite sources as `[n]`
   and say when the answer is not in the docs. Question, page context,
   selection, history and excerpts are capped at 12,000 characters.
3. **Citations** — only `[n]` references present in the answer and within range
   become citations (`index`, `slug`, `title`, `anchor`, `url`, `md_url`,
   400-character `excerpt`). Answers render as plain text (React-escaped).
4. **Refusals** — zero excerpts or a refusal-like answer returns
   `no_answer: true` with the configured support email/URL and no citations.
5. **Limits** — 20 requests/min per salted IP hash and 120/min per site
   (`nvoos_docs_hub_assistant_rate_limit`), optional daily request cap,
   30 s default timeout, 256 KB provider response cap. Events: `ai_answer`
   (refusal, tokens, model, cited slugs — question text only when
   `analytics_store_questions` is enabled) and `ai_feedback`.

Streaming is not used in 0.11.0 — the drawer shows a typing indicator and
makes one synchronous completion per question.

### Settings reference

| Setting | Default | Notes |
|---------|---------|-------|
| `assistant_mode` | `off` | `off`, `nvoos` (base plugin active only) or `byok` |
| `assistant_provider` | `openai_compat` | `openai_compat`, `anthropic`, `gemini`, `ollama` |
| `assistant_model` | provider default | `gpt-4o-mini`, `claude-3-5-haiku-latest`, `gemini-2.0-flash`, `llama3.2:3b` |
| `assistant_base_url` | provider default | HTTPS required; loopback HTTP allowed for local Ollama/LM Studio |
| `assistant_api_key` | — | Write-only; stored in option `nvoos_docs_hub_assistant_key` (non-autoloaded) or constant `NVOOS_DOCS_HUB_ASSISTANT_KEY` |
| `assistant_starter_questions` | — | Newline list, max 6 × 160 characters |
| `assistant_support_email` / `assistant_support_url` | — | Shown when the assistant cannot answer |
| `assistant_max_tokens` | `700` | 100–2000 |
| `assistant_daily_request_cap` | `0` | 0 = unlimited |
| `assistant_timeout` | `30` | Seconds, 5–120 |
| `analytics_store_questions` | `false` | Opt-in: store question text (≤ 200 chars) on `ai_answer` events |

### Filters

| Filter | Description |
|--------|-------------|
| `nvoos_docs_hub_assistant_system_prompt` | Replace the default system prompt. Receives `$prompt, $settings` |
| `nvoos_docs_hub_assistant_provider` | Override the provider instance before the call. Receives `$provider, $settings` |
| `nvoos_docs_hub_assistant_rate_limit` | Override the rate-limit decision (`allowed`, `retry_after`, `limit`, `remaining`). Receives `$limited` |
| `nvoos_docs_hub_assistant_nvoos_available` | Force NV oOS provider availability. Receives `$available` |
| `nvoos_docs_hub_assistant_nvoos_router` | Supply the language model router instance. Receives `$router, $messages, $options` |
| `nvoos_docs_hub_assistant_nvoos_options` | Filter the router options (`max_tokens`, `temperature`, `model`). Receives `$router_options, $messages` |

### Analytics

When analytics are enabled, the Insights screen gains an **Assistant** tab
(answers, refusals, tokens, feedback up/down, satisfaction, top cited pages,
recent refusals and feedback) and the export dataset `assistant`
(`metric,slug,total` rows for `ai_answer`, `ai_refusal`, `ai_tokens`,
`ai_cited`, `ai_feedback_up`, `ai_feedback_down`). Question text is not stored
by default.

---

## Docs Editor (since v0.12.0)

Subject-matter experts can create and edit documentation from WordPress admin — Markdown + frontmatter form, content checks, sanitized preview, drafts and publishing, revisions with diff/restore, media uploads and content-relative images — without Git. The editor is **off by default**: enable it under **Settings → NV oOS Docs Hub → Docs Editor**, then open **Settings → Docs Editor** (`options-general.php?page=nvoos-docs-hub-editor`). Pages imported from GitHub repositories can optionally be proposed as pull requests (GitHub PR authoring, off by default — see below). Full reference: [`docs/editor.md`](docs/editor.md).

### Settings

| Setting | Default | Notes |
|---------|---------|-------|
| `editor_enabled` | `false` | Master switch for the editor screen, REST endpoints and the "Edit this page" link |
| `editor_editable_sources` | `['uploads']` | Editable source IDs; always intersected with the writable allowlist (`uploads` only) — repository, add-on and `.context` pages stay read-only; remote pages can be proposed when GitHub PR authoring is enabled |
| `revisions_max` | `20` | Revisions kept per page (1–100); oldest pruned first |
| `github_pr_mode_enabled` | `false` | GitHub PR authoring master switch (requires a write token — see below) |

### Capability model

The editor checks the custom capability **`nvoos_docs_edit`**, mapped through `map_meta_cap` to **`manage_options`** by default. Change it with the `nvoos_docs_hub_edit_capability` filter (e.g. return `edit_others_posts` to let Editors edit docs). Every `/editor/*` route requires, in order: the editor enabled, `nvoos_docs_edit` and a valid `wp_rest` nonce (`X-WP-Nonce` or `_wpnonce`); media uploads additionally require the core `upload_files` capability.

### Editor screen

**Settings → Docs Editor** renders: a searchable page list (plus any Markdown files in the uploads content root not yet indexed) and **New page**; a frontmatter form (title, description, slug, order, status, type, tags, keywords, audience, owner, verification status/expiry, hidden, noindex, searchable, boost, aliases); a Markdown textarea and change summary; live lint from the same engine as `wp nvoos-docs lint`; a **Preview** toggle rendered by `NV_oOS_Docs_Hub_Renderer` (wp_kses allowlist); revisions with **View changes** diff and **Restore**; **Rename** (old slug added to `aliases`); **Insert media** via the WordPress media library; rebuild status polling `GET /rebuild/status`; and the last 20 edit-log entries. No inline scripts — behaviour lives in `assets/admin/docs-hub-editor.js` with localized config `window.NVOOS_DH_EDITOR` and scoped CSS (`assets/admin/docs-hub-editor.css`); settings-page assets are not loaded there. Deep-link with `options-general.php?page=nvoos-docs-hub-editor&slug={slug}`.

### Drafts, revisions and the safe writer

- **Drafts** — **Save draft** sets frontmatter `status: draft`; **Publish** sets `status: published`. Drafts remain hidden from visitors by the existing visibility rules; identical saves are a no-op (no write, no snapshot, no rebuild).
- **Safe writer (`NV_oOS_Docs_Hub_Writer`)** — containment inside the uploads content root, symlink checks on every segment, no traversal or absolute paths, depth/length caps, 1 MB file cap, atomic temp + rename writes, unknown frontmatter preserved. Error codes: `invalid_path`, `not_editable`, `too_large`, `already_exists`, `write_failed`, `not_found`, `invalid_slug`, `invalid_content`, `invalid_root`, `read_failed`.
- **Revisions (`NV_oOS_Docs_Hub_Revisions`)** — snapshots under `uploads/nvoos-docs-hub/revisions/{slug-with-__}-{md5-8}/{id}.md` + `{id}.json` sidecar (`id` = `Ymd\THis\Z-u{user_id}-{6hex}`; the sidecar never stores page content); bounded line-based diff; restore snapshots the current content first.

### Media and relative assets

`NV_oOS_Docs_Hub_Media` accepts `png`, `jpg`, `jpeg`, `webp`, `gif`, `avif` up to 5 MB (SVG and executable files rejected, HTTP 415; MIME verified with `wp_check_filetype_and_ext()`), stores uploads under `uploads/nvoos-docs-hub/content/{folder}` (default `assets`) with unique names and atomic writes. Content-relative images are served from `/{base}/_assets/{path}` (rewrite rule, realpath containment, symlink rejection, no directory listing, `Cache-Control: public, max-age=86400`, `X-Content-Type-Options: nosniff`, weak ETag, `Last-Modified`, `If-None-Match` → 304) and are excluded from the routes rate limiter and from the page index. Both the PHP renderer (`asset_base_url` argument) and the SPA (`resolveLocalAssetSrc`) rewrite relative image sources (`diagram.png`, `./images/a.png`, `../assets/a.png`) against the page directory; absolute URLs, protocol-relative URLs and site-root paths are untouched. Images get `loading="lazy"` and `decoding="async"`. New lint codes: `unsupported_asset`, `missing_asset`, `oversized_asset`.

### "Edit this page" link

When the editor is enabled and the user has `nvoos_docs_edit`, `build_config()` adds `editor_enabled`, `can_edit: true` and `editor_url_template` (`wp-admin/options-general.php?page=nvoos-docs-hub-editor&slug={slug}`); the SPA footer shows **✏ Edit this page**. Visitors and users without the capability receive no editor config and keep the existing **✏ Edit on GitHub** link when configured.

### Audit log, privacy and uninstall

`NV_oOS_Docs_Hub_Edit_Log` stores a 200-entry ring buffer in the non-autoloaded option `nvoos_docs_hub_edit_log` (`time`, `user_id`, `slug`, `action` create/update/rename/restore/propose, optional `meta` with `new_slug`, `revision`, `message`, `branch`, `pr_url`; never page content). The suggested privacy policy content explains the log; the WordPress personal-data exporter includes the matching user's entries (`group_id: nvoos-docs-hub-edits`) and the eraser anonymises them; uninstall deletes the option, the GitHub write token option and the revisions tree.

### GitHub PR authoring (since v0.13.0)

Optional, **off by default**. Enable **GitHub PR Authoring** under **Settings → NV oOS Docs Hub** and save a GitHub token with write access to Contents and Pull requests (fine-grained: Contents and Pull requests read/write; classic: `repo` scope) — or define the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant in `wp-config.php`. The token lives in the non-autoloaded option `nvoos_docs_hub_github_write_token`, is masked to the last 4 characters in the settings, is never sent to the browser or included in errors/logs, and is deleted on uninstall.

- **Page list** — when PR authoring is enabled *and* a token is configured (`github_pr.available` in `GET /editor/pages`), remote pages are appended to the Docs Editor list with a **GitHub PR** badge (`propose: true`, `editable: false`, `remote: { owner, repo, path, remote_url }`).
- **Editing** — `GET /editor/page?slug=` returns remote pages read-only (cached copy + frontmatter + lint). The toolbar hides **Publish**, **Save draft**, **Insert media** and **Rename** and shows **Propose change**; after a confirmation dialog the editor calls `POST /editor/propose` with `confirm: true`.
- **Flow (`NV_oOS_Docs_Hub_GitHub_PR`)** — resolves the repository default branch and uses the configured remote-repo ref when it names an existing branch; creates branch `nvoos-docs-{slug}-{UTC timestamp}`; reads the file SHA on the new branch; commits the composed Markdown document via the Contents API; opens a pull request (never merges it). Requests go only to `https://api.github.com` via `wp_safe_remote_request()` with no cookies, redirects disabled, a 20 s timeout and a 1 MB response cap. Page size cap 1 MB; titles, summaries and PR bodies are sanitized.
- **Errors** — sanitized `WP_Error` codes: `pr_disabled`, `pr_token_missing`, `confirmation_required`, `not_remote`, `too_large`, `github_auth`, `github_forbidden`, `github_rate_limited` (HTTP 429 + `retry_after`), `github_not_found`, `file_not_found`, `branch_exists`, `github_conflict`, `github_unprocessable`, `github_unavailable`, `github_timeout`, `github_unreachable`, `github_malformed`; any echoed token is redacted.
- **Audit & privacy** — the edit log records a `propose` action with the branch name and pull request URL; the privacy exporter adds the `Proposed change` action label plus **Branch** and **Pull request** fields.

---

## Guest / Public Access

The shortcode is designed for **public-facing pages** — no login is required by default.

### How it works

- The **Allow Public (Guest) Access** setting (**Settings → NV oOS Docs Hub**) controls whether unauthenticated visitors can reach the REST endpoints (`/manifest`, `/pages/`, `/search`).
- When **enabled** (default): all visitors see the documentation browser. The React SPA makes requests without an authentication header so third-party REST auth plugins cannot accidentally block guests.
- When **disabled**: guests receive an HTTP 401 from the REST API and the SPA displays an error state. Logged-in users of any role are always allowed through.

### `.context/` files are always admin-only

Even when public access is enabled, pages whose `source` is `context` (i.e. files from the `.context/` directory) are **never** served to non-administrators:
- The manifest strips those groups for non-admins.
- Direct page requests for context slugs return HTTP 403.

This ensures internal agent-context documentation is never exposed to the public regardless of the public access setting.

### Restricting access programmatically

Use the `nvoos_docs_hub_can_render` filter to suppress the shortcode entirely:

```php
// Only show docs to logged-in users.
add_filter( 'nvoos_docs_hub_can_render', function( $can ) {
    return is_user_logged_in();
} );
```

Use the `nvoos_docs_hub_can_read_section` filter to restrict individual sections:

```php
// Hide the "internal" section from non-admins.
add_filter( 'nvoos_docs_hub_can_read_section', function( $can, $slug ) {
    if ( str_starts_with( $slug, 'internal/' ) ) {
        return current_user_can( 'manage_options' );
    }
    return $can;
}, 10, 2 );
```

### Admin notice

When an administrator views a page containing `[nvoos_docs]` while **Allow Public (Guest) Access** is disabled, a dismissible admin notice appears with a direct link to the settings page.

---

## REST API

Base: `GET /wp-json/nvoos-docs/v1`

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| GET | `/manifest` | Public | Full manifest (tree, slug_map) |
| GET | `/pages/{slug}` | Public | Rendered page content + TOC |
| GET | `/search?q=…` | Public | Search 2.0 results: `limit` (default `search_max_results`, max 50), `offset`, `source`, `tag`, `type` (`tutorial`/`how-to`/`reference`/`explanation`) → `{ results, total, query, limit, offset, fallback? }`. Each result: `slug,title,description,snippet,highlights,anchor,score,match_type,url,md_url,source,plugin_name,type,excerpt`. Weak ETag + `If-None-Match` → 304 on public responses. |
| POST | `/rebuild` | `manage_options` + nonce | Enqueue a chunked rebuild (HTTP 202). Pass `?sync=1` for inline rebuild. |
| GET | `/rebuild/status` | `manage_options` | Current rebuild progress snapshot (phase, processed/total, errors). |
| POST | `/rebuild/cancel` | `manage_options` + nonce | Cancel an in-flight rebuild. |
| POST | `/rebuild/resume` | `manage_options` + nonce | Resume a stalled or failed rebuild. |
| GET | `/health` | `manage_options` | Index statistics + last rebuild summary. |
| POST | `/events` | Public | Batch analytics events (`page_view`, `search`, `search_click`, max 25 per request, ≤ 16 KB body). Returns 204 no-op when analytics are off or DNT/GPC is set; returns `{ accepted, skipped }` when enabled. |
| POST | `/feedback` | Public | Submit feedback (`slug`, `kind` page/section/code/suggestion/ai, `rating` up/down, `comment` ≤ 2000 chars, optional `section_anchor`, `code_hash`, `page_url`, `reason`, `email` when enabled). Honeypot field `nvoos_docs_hp`; 403 when feedback is off. |
| POST | `/assistant/ask` | Public when the assistant is enabled | Grounded docs answer: `{ question (2–2000 chars), page?, selection? (≤ 1500), history? (≤ 6 turns × 1200 chars) }` → `{ answer, citations, no_answer, support, model }`. `Cache-Control: no-store`; 404 when disabled; 429 + `Retry-After`; see [`docs/assistant.md`](docs/assistant.md). |
| POST | `/assistant/test` | Admin + `X-WP-Nonce` | Tiny connectivity completion with the saved config → `{ ok, provider, model, latency_ms, error? }`. Never returns the API key. |
| POST | `/assistant/feedback` | Public when the assistant is enabled | Thumbs feedback `{ rating: "up"|"down", slug? }` → `{ recorded, event, feedback }`; records an `ai_feedback` event and a feedback row with kind `ai`. |
| GET | `/editor/pages` | `nvoos_docs_edit` + `X-WP-Nonce` | List editable pages + metadata (`types`, `statuses`, `verification_statuses`, `revisions_max`, `editable_sources`). `Cache-Control: no-store`; requires `editor_enabled`. |
| GET | `/editor/page?slug=` | `nvoos_docs_edit` + `X-WP-Nonce` | Read a page: Markdown body (without frontmatter), frontmatter, lint items and revisions list. |
| POST | `/editor/save` | `nvoos_docs_edit` + `X-WP-Nonce` | Create (`new_path`) or update (`slug`) with `content`, `frontmatter`, `status` (`publish`/`draft`/`deprecated`) and optional `message`. Returns `unchanged`, revision ID, lint and rebuild summary. |
| POST | `/editor/preview` | `nvoos_docs_edit` + `X-WP-Nonce` | Render sanitized HTML (`{ html, lint }`) from `content` + `frontmatter` without writing. |
| GET | `/editor/revisions?slug=` | `nvoos_docs_edit` + `X-WP-Nonce` | Revision list for a page (newest first). |
| GET | `/editor/diff?slug=&from=&to=` | `nvoos_docs_edit` + `X-WP-Nonce` | Line diff (`from`/`to` = revision ID or `current`). |
| POST | `/editor/restore` | `nvoos_docs_edit` + `X-WP-Nonce` | Restore a revision (`slug`, `id`); snapshots current first; enqueues rebuild. |
| POST | `/editor/rename` | `nvoos_docs_edit` + `X-WP-Nonce` | Rename a page (`slug`, `new_slug`); old slug becomes an alias; enqueues rebuild. |
| POST | `/editor/media` | `nvoos_docs_edit` + `upload_files` + `X-WP-Nonce` | Multipart image upload (`file`, optional `directory`, `slug`) → `{ relative_path, filename, mime, bytes, url, relative_link?, markdown? }`. |
| POST | `/editor/propose` | `nvoos_docs_edit` + `X-WP-Nonce` + PR authoring enabled with a token + `confirm: true` | Propose a remote page change as a GitHub pull request (`slug`, `content`, `frontmatter`, optional `message`). Creates a branch, commits the Markdown file and opens a pull request (never merged) → `{ slug, owner, repo, path, base, branch, title, pr_number, pr_url, commit, relative_path, lint }`. See [`docs/editor.md`](docs/editor.md#github-pr-authoring-mode-since-v0130). |
| GET | `/feedback` | `nvoos_docs_hub_insights_capability` (default `manage_options`) | Feedback list with `since`, `until`, `kind`, `rating`, `slug`, `source_class`, `dismissed` (`open`/`dismissed`), `page`, `per_page` (≤ 100) → `{ items, total, pages }`. |
| POST | `/feedback/dismiss` | Admin + `X-WP-Nonce` / `_wpnonce` | Mark a feedback row dismissed (clears the analytics cache). |
| GET | `/insights/export` | Admin + `X-WP-Nonce` / `_wpnonce` | Stream a CSV (`dataset=events|feedback|searches|assistant`, optional `from`/`to`), formula-injection escaped. |

> Since v0.2.0, `POST /rebuild` is **asynchronous by default** — it returns immediately with HTTP 202 and a `{ job_id, status: "queued" }` body. The job runs in WP-Cron ticks; poll `/rebuild/status` to display progress. Pass `?sync=1` (legacy) to run the entire rebuild inline in one request.

### Rebuild triggers (since v0.4.1)

Because the NV oOS base plugin updates **in place** (the built-in updater copies files over the live plugin directory and never fires `upgrader_process_complete`), the Docs Hub subscribes to its own invalidation signals instead:

| Trigger | Behaviour |
|---|---|
| NV-oOS plugin update (`wp_mcp_ai_plugin_updated` action) | Cache cleared + async rebuild enqueued. Cached remote file content is preserved so an update does not re-fetch every Markdown file from GitHub. |
| NV-oOS plugin activation / deactivation | Cache cleared + async rebuild enqueued (scoped to `mcp-ai-wpoos*` / `nvoos-docs-hub` plugins only). |
| `admin_init` version-mismatch guard | If the manifest's stored addon/base versions (`version`, `base_version`) differ from the installed versions, a rebuild is enqueued on the first admin visit — covering manual file replacement and restores. |

### Broken-link detection & suggestions (since v0.4.1)

- `detect_broken_links()` resolves relative links against the indexed slug map before falling back to filesystem checks, so repo-relative links on remote-only indexes are no longer flagged as broken.
- `suggest_fix()` fuzzy matching is case-insensitive and compares both the filename stem and the normalized target path, so moved files produce correct suggestions; confidence is clamped to [0.3, 1.0].

---

## WP-CLI

```bash
# Async chunked rebuild (default, runs across WP-Cron ticks)
wp nvoos-docs rebuild

# Inline rebuild (legacy single-request behaviour, used by tests)
wp nvoos-docs rebuild --sync
# or the back-compat alias
wp nvoos-docs sync

# Resume a previously failed or canceled rebuild
wp nvoos-docs rebuild --resume

# Cancel an in-flight rebuild
wp nvoos-docs rebuild --cancel

# Clear all cached data
wp nvoos-docs clear

# Show index statistics + current rebuild phase / cursor
wp nvoos-docs status

# Audit indexed docs (frontmatter/structure); --format=json, --strict
wp nvoos-docs lint

# Content health snapshot (expired, stale, unowned, broken links, lint)
wp nvoos-docs audit
wp nvoos-docs audit --format=json

# Stamp verification frontmatter (uploads source by default)
wp nvoos-docs verify getting-started --days=90 --status=verified
wp nvoos-docs verify getting-started --no-verify

# Privacy-first traffic / search / feedback summary
wp nvoos-docs stats --days=30 --format=json
```

---

## Analytics, feedback & insights (since v0.8.0)

Analytics and feedback are **opt-in and disabled by default**. Full details —
tables, metrics, retention, DNT/GPC, privacy tools, CLI and API examples — live in
[`docs/analytics-privacy.md`](docs/analytics-privacy.md).

- **Events:** `page_view`, `search`, `search_click` (client); `page_read`,
  `feedback`, `ai_answer`, `ai_feedback` (server). Stored in
  `{prefix}nvoos_docs_events` with a `{prefix}nvoos_docs_daily` rollup table.
  Only a coarse `source_class` (`human`, `agent`, `crawler`, `unknown`) is stored;
  raw IP addresses and user agents are never persisted.
- **Feedback:** page widget under the article plus optional compact section (`##`)
  and code-block widgets, toggled by the `feedback_types` setting. Stored in
  `{prefix}nvoos_docs_feedback` (upgraded Phase 1 table).
- **Insights:** **Settings → Docs Hub Insights** (submenu of Settings,
  capability filterable via `nvoos_docs_hub_insights_capability`). Tabs: Traffic,
  Search, Feedback, Content health. Works with analytics off (content health
  remains available).
- **Retention:** `analytics_retention_days` (1–365, default 90); daily cron
  `nvoos_docs_hub_prune_events` deletes older events/daily rows. Daily
  `nvoos_docs_hub_audit_cron` refreshes the stored audit snapshot.
- **Privacy:** `Sec-GPC: 1` and `DNT: 1` skip analytics (filter
  `nvoos_docs_hub_respect_dnt`); suggested policy content, exporter and eraser
  are registered on `admin_init`.

---

## Search 2.0 (since v0.9.0)

Full-body, heading-aware search with field weighting, phrases, prefixes,
bounded typo tolerance, synonyms, boosts, highlighted snippets, filters and a
dedicated results page. The search bundle is built during every rebuild
(sync and chunked) and promoted atomically with the manifest; legacy v1 index
rows fall back gracefully.

- **Index:** pages are chunked at `##`/`###` headings (code fences stay
  atomic, 600 chars/chunk, 200 chunks/page, 8 MB budget) with `doc_freq` for
  IDF.
- **Matching:** exact tokens, prefix (`depl` → deploy), quoted phrases
  (`"deploy the plugin"`), bounded edits (terms ≥ 4 chars, distance 1–2) and
  synonym expansion at 0.7×.
- **Ranking:** title 10 · keywords 6 · description 5 · headings 4 · body 1,
  `1 + log(tf)` × IDF × `boost` (0.1–10); groups title > heading/phrase >
  body.
- **Results:** best-chunk snippet (≤ 240 chars) with character-offset
  `highlights`, `anchor`, `match_type`, `url` and `md_url`.
- **UI:** `/search?q=…` results page (hash `#/search` and island
  `MemoryRouter`) with React-rendered `<mark>` highlights, source/type/tag
  filters, 10/page pagination, and a combobox search box with a “See all N
  results” footer.
- **MCP / retrieval:** the MCP `search` tool delegates to the same engine
  (`offset` supported), and `NV_oOS_Docs_Hub_Search::search_chunks()` returns
  `{ slug, title, anchor, text, url, score }` for RAG use.

See [`docs/search.md`](docs/search.md) for the full reference.

---

## Pretty URLs, SEO & structured data (since v0.10.0)

Route mode turns each public documentation page into a real, indexable URL
`/{base}/{slug}` (base default `docs`) while keeping the shortcode, block,
hash and island modes unchanged. It is off for upgrades until enabled and on
by default for fresh installs.

- **Server-rendered page:** full HTML document with the pre-rendered
  `<article class="dh-prerender">` content (sanitized through an explicit
  `wp_kses()` allowlist) that the SPA hydrates in browser mode; crawlers and
  no-JS visitors see the complete page.
- **Metadata:** title, meta description, canonical, robots, Open Graph,
  Twitter cards, keywords, prev/next links and a schema.org JSON-LD `@graph`
  (Organization, WebSite, WebPage, BreadcrumbList, TechArticle + frontmatter
  `structuredData`). Noindex pages omit JSON-LD.
- **Sitemap:** canonical route URLs with `lastmod`; no entries (and never hash
  fragments) when route mode is off.
- **Redirects:** frontmatter `aliases`/`redirect_from` and automatic rename
  history 301 to the current page or `.md` URL; `wp nvoos-docs redirects`
  lists the map.
- **Caching & negotiation:** weak ETag/304, `Vary: Accept`, `Link` headers,
  and `Accept: text/markdown` returns the Markdown export.
- **Search route:** `/{base}/search` serves a noindex shell that boots the SPA
  results page.

See [`docs/routing-and-seo.md`](docs/routing-and-seo.md) for the full
reference (settings, filters, template markup and status codes).

---

## Settings

**Settings → NV oOS Docs Hub**

| Setting | Description |
|---------|-------------|
| Enable Docs Hub | Master on/off switch |
| **Allow Public (Guest) Access** | When on (default), all visitors can read docs without logging in. When off, a WordPress account is required. |
| **Layout mode** | Default app-shell layout for the shortcode/block: `locked` (default), `bounded`, or `auto` |
| **Theme token source** | `auto` (map verified design-system tokens with local fallbacks), `nds` or `plugin` (ignore design-system tokens) |
| Review interval (days) | Age after which a page without a verification block is flagged as stale by the linter (default 90) |
| Enable analytics | Opt-in privacy-first event collection (default off) |
| Analytics retention (days) | Days to keep events and daily rollups (1–365, default 90) |
| Enable feedback | Show the feedback widgets and accept `POST /feedback` (default off) |
| Feedback types | Widgets to enable: `page` (always on), `section`, `code` |
| Collect feedback email | Show an optional email field on page feedback (default off) |
| **Site description** | Short description used by discovery/documentation surfaces (e.g. `llms.txt`); falls back to the site tagline |
| Sources | Which sources to scan (base, addons, root, custom) |
| Context files | Whether to include `.context/*.md` files (always admin-only in REST responses) |
| Default theme | `light` or `dark` |
| Enable search | Toggle search box |
| **Search: Maximum results** | Default `limit` for the results page and REST API (1–50, default 20) |
| **Search: Typo tolerance** | Bounded fuzzy matching for query terms of 4+ characters (default on) |
| **Search: Search results page** | Show the “See all results” link and the `/search` results page (default on) |
| **Search: Synonyms** | Optional `term => synonym1, synonym2` rules, one per line |
| Enable sidebar | Toggle left sidebar |
| Default home page | Slug shown when the user first opens the browser |
| GitHub repo URL | Optional link displayed in the header |
| Rebuild interval | Cron frequency (`hourly`, `twicedaily`, `daily`) |
| **Docs Editor: Enable** | Opt-in admin editor, `/editor/*` REST routes and the "Edit this page" link (default off) |
| **Docs Editor: Editable sources** | Source IDs the editor may write to (default `uploads`; always intersected with the writable allowlist) |
| **Docs Editor: Revisions max** | Revisions kept per page (1–100, default 20) |
| **GitHub PR Authoring: Enable** | Opt-in pull-request proposals for remote-repository pages from the Docs Editor (default off; never auto-merges) |
| **GitHub PR Authoring: Write Token** | Write-scoped GitHub token stored separately in a non-autoloaded option (or the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant); masked, never sent to the browser |

---

## Filters & Actions

### Filters

| Filter | Description |
|--------|-------------|
| `nvoos_docs_hub_sources` | Array of source definitions (`type`, `root`, `plugin_name`) |
| `nvoos_docs_hub_excluded_globs` | Array of glob patterns to exclude. Defaults to a built-in list (`vendor/`, `node_modules/`, `bower_components/`, `.git/`, `.github/`, `dist/`, `build/`, `coverage/`, `tests/fixtures/`, `LICENSE.md`, `LICENSE.txt`, `CODE_OF_CONDUCT.md`, `THIRD_PARTY_NOTICES.md`). Return `[]` to opt out of all defaults. |
| `nvoos_docs_hub_force_include_globs` | Array of glob patterns that override `nvoos_docs_hub_excluded_globs` (re-admit specific vendored docs). |
| `nvoos_docs_hub_pruned_dir_names` | Array of directory basenames pruned during recursive scans (default: `vendor`, `node_modules`, `bower_components`, `.git`, `.github`, `.svn`, `dist`, `build`, `coverage`). |
| `nvoos_docs_hub_source_priority` | Map of source key → priority integer used by the indexer to award canonical slugs (`root` outranks `addons` so the plugin-root README wins the `readme` slug). |
| `nvoos_docs_hub_rebuild_chunk_size` | Number of files processed per chunked-rebuild tick (default `25`). |
| `nvoos_docs_hub_rebuild_tick_budget` | Per-tick wall-clock budget in seconds (default `15`). |
| `nvoos_docs_hub_max_files_total` | Aggregate cap on total indexed files per rebuild (default `5000`). |
| `nvoos_docs_hub_remote_max_files` | Per-repository cap on remote Markdown / `.txt` files fetched during a rebuild (default `500`; receives `$max, $owner, $repo`). Selection filters and Excluded paths apply before the cap — see [`docs/remote-repos.md`](docs/remote-repos.md#file-cap-and-large-repositories). |
| `nvoos_docs_hub_default_owner` | Default owner applied when a page has no frontmatter `owner` (receives `$owner, $slug, $relative_path`). Applied by the indexer (stored on the manifest entry and counted by the ownership audit) and the lint engine (clears `missing_owner`). |
| `nvoos_docs_hub_lint_max_words` | Word-count limit before a `page_too_long` lint warning is emitted (default `5000`; return `0` to disable; receives `$max_words, $slug, $relative_path`). |
| `nvoos_docs_hub_lint_search_truncation_warning` | Whether a size-trimmed search bundle records the `search_index_truncated` manifest lint warning (default `true`; the bundle's `truncated` flag is unaffected). |
| `nvoos_docs_hub_broken_link_out_of_scope` | Return `true` to ignore a broken link target that points outside the indexed docs tree (receives `$out_of_scope, $href_path, $relative_path, $href`; default `false`). |
| `nvoos_docs_hub_brand` | Filter the fully resolved Docs Hub brand identity (logo light/dark, name, tagline, favicon, OG image, accent, social; receives `$brand, $args, $kit`). Resolved from the Design System brand kit + settings; use this to override everything. |
| `nvoos_docs_hub_brand_accent` | Filter the brand accent colour (a validated hex/rgb/hsl value applied to `--dh-accent-brand`). |
| `nvoos_docs_hub_can_read_section` | Return `false` or `WP_Error` to restrict public REST access to a specific slug |
| `nvoos_docs_hub_can_render` | Return `false` to suppress the shortcode/block output entirely (e.g. for role-gating) |
| `nvoos_docs_hub_manifest` | Filter the final manifest array before caching |
| `nvoos_docs_hub_page` | Filter a page payload array before caching |
| `nvoos_docs_hub_page_content` | Filter the raw Markdown string before caching |
| `nvoos_docs_hub_analytics_retention_days` | Analytics retention window in days (clamped 1–365) |
| `nvoos_docs_hub_search_weights` | Field weights map for search scoring (default `title` 10, `keywords` 6, `description` 5, `headings` 4, `body` 1) |
| `nvoos_docs_hub_search_stopwords` | List of ignored query stopwords |
| `nvoos_docs_hub_search_synonyms` | Map of `term => string[]` synonym expansions (merged with the settings synonyms) |
| `nvoos_docs_hub_search_fuzzy` | Whether bounded typo tolerance runs (default: the `search_fuzzy_enabled` setting) |
| `nvoos_docs_hub_search_index_max_bytes` | Serialized search bundle size budget in bytes (default 8 MB) |
| `nvoos_docs_hub_search_chunks_per_page` | Maximum chunks stored per page (default 200) |
| `nvoos_docs_hub_search_chunk_max_chars` | Maximum characters per chunk (default 600) |
| `nvoos_docs_hub_agent_user_agents` | Traffic-classification regex lists (`crawler` / `agent`) |
| `nvoos_docs_hub_respect_dnt` | Whether `Sec-GPC: 1` / `DNT: 1` skip analytics (default `true`) |
| `nvoos_docs_hub_analytics_cache_ttl` | Insights summary cache TTL in seconds (default 300) |
| `nvoos_docs_hub_analytics_summary` | Filter the computed analytics summary before caching |
| `nvoos_docs_hub_insights_capability` | Capability required for Insights and feedback admin endpoints (default `manage_options`) |
| `nvoos_docs_hub_feedback_kinds` | Allowed public feedback kinds (default page + suggestion + enabled section/code) |
| `nvoos_docs_hub_feedback_origin_check` | Require a matching `Origin` header when present (default `true`) |
| `nvoos_docs_hub_verify_sources` | Sources editable by `wp nvoos-docs verify` (default `['uploads']`) |
| `nvoos_docs_hub_verify_base_dir` | Base directory used by the verification frontmatter writer |
| `nvoos_docs_hub_edit_capability` | WordPress capability that grants `nvoos_docs_edit` for the Docs Editor (default `manage_options`) |
| `nvoos_docs_hub_editable_sources` | Editable source IDs for the Docs Editor; always intersected with `['uploads']` |
| `nvoos_docs_hub_revisions_max` | Revisions kept per page (clamped 1–100, default 20) |
| `nvoos_docs_hub_media_max_bytes` | Maximum Docs Editor image upload size in bytes (default 5,242,880) |
| `nvoos_docs_hub_media_extensions` | Allowed image extensions for uploads and `_assets` (default `png, jpg, jpeg, webp, gif, avif`; intersected with the hard allowlist — no SVG) |
| `nvoos_docs_hub_asset_base_url` | Public base URL for content-relative assets (default `{home}/{route_base}/_assets`) |

### Actions

| Action | Description |
|--------|-------------|
| `nvoos_docs_hub_before_rebuild` | Fired before a full rebuild starts |
| `nvoos_docs_hub_after_rebuild` | Fired after a full rebuild completes. Receives `$result` array |
| `nvoos_docs_hub_rebuild_phase` | Fired on every phase transition of the chunked rebuild pipeline. Receives `$phase, $state` so dashboards can hang off it. |
| `nvoos_docs_hub_schema_installed` | Fired after the Phase 2 tables are installed or upgraded. Receives `$version`. |
| `nvoos_docs_hub_event_recorded` | Fired after an analytics event row is written. Receives `$id, $type, $args`. |
| `nvoos_docs_hub_feedback_recorded` | Fired after a feedback row is inserted. Receives `$id, $args`. |
| `nvoos_docs_hub_page_verified` | Fired after `verify` updates a page's frontmatter. Receives `$slug, $result`. |
| `nvoos_docs_hub_search_index_truncated` | Fired when the search bundle had to be trimmed to fit its size budget. Receives the truncated bundle. |

---

## Caching

Pages are cached in two layers:

1. **Filesystem** — JSON files in `wp-content/uploads/nvoos-docs-hub/` (protected by `.htaccess` and `index.php` guards)
2. **WordPress transients** — fast key–value cache with 1-hour TTL

The filesystem cache acts as a warm-up source when transients expire.

Cache is automatically invalidated when any plugin is activated or deactivated.
Manual invalidation is available via the **Settings** page rebuild button, WP-CLI `wp nvoos-docs clear`, or the REST `POST /rebuild` endpoint.

---

## Development

```bash
# Install JS dependencies
cd addons/docs-hub && npm install

# Build (production)
npm run build

# Watch mode (development)
npm run watch

# Type check
npm run typecheck

# Lint
npm run lint
```

---

## File Structure

```
addons/docs-hub/
├── nvoos-docs-hub.php              ← Entry point
├── uninstall.php                   ← Cleanup on delete
├── composer.json
├── package.json
├── esbuild.config.js
├── includes/
│   ├── class-nvoos-docs-hub-plugin.php   ← Core singleton
│   ├── class-nvoos-docs-hub-scanner.php  ← File discovery
│   ├── class-nvoos-docs-hub-indexer.php  ← Manifest builder
│   ├── class-nvoos-docs-hub-search-indexer.php ← Search index v2 chunker/bundle
│   ├── class-nvoos-docs-hub-search.php   ← Search engine (scoring, snippets, chunks)
│   ├── class-nvoos-docs-hub-cache.php    ← Two-layer cache
│   ├── class-nvoos-docs-hub-cli.php      ← WP-CLI commands
│   ├── class-nvoos-docs-hub-lint.php     ← Content linter
│   ├── class-nvoos-docs-hub-writer.php   ← Safe document writer (Docs Editor)
│   ├── class-nvoos-docs-hub-revisions.php ← Revision snapshots/diff/restore
│   ├── class-nvoos-docs-hub-media.php    ← Image uploads + `_assets` route
│   ├── class-nvoos-docs-hub-edit-log.php ← Edit audit log ring buffer
│   ├── class-nvoos-docs-hub-github-pr.php ← GitHub PR authoring (branch/commit/PR)
│   ├── admin/
│   │   ├── class-nvoos-docs-hub-settings.php
│   │   └── class-nvoos-docs-hub-editor.php ← Docs Editor admin screen
│   ├── block/
│   │   ├── block.json
│   │   └── class-nvoos-docs-hub-block.php
│   ├── jobs/
│   │   └── class-nvoos-docs-hub-rebuild-job.php
│   ├── rest/
│   │   ├── class-nvoos-docs-hub-rest.php
│   │   └── class-nvoos-docs-hub-editor-rest.php ← `/editor/*` routes
│   └── shortcode/
│       └── class-nvoos-docs-hub-shortcode.php
├── src/
│   ├── index.tsx                   ← React entry point
│   ├── App.tsx                     ← Root component
│   ├── api/manifest-client.ts      ← REST client + sessionStorage cache
│   ├── search/flexsearch-adapter.ts
│   ├── components/
│   │   ├── Breadcrumbs.tsx
│   │   ├── Callout.tsx
│   │   ├── CodeBlock.tsx
│   │   ├── ContentArea.tsx
│   │   ├── PrevNext.tsx
│   │   ├── RightTOC.tsx
│   │   ├── SearchBox.tsx
│   │   └── Sidebar.tsx
│   ├── routes/
│   │   ├── DocPage.tsx
│   │   ├── SearchResults.tsx
│   │   └── NotFound.tsx
│   ├── styles/main.css
│   └── theme/tokens.ts
├── assets/dist/
│   ├── docs-hub.js                 ← Built bundle (git-ignored)
│   └── docs-hub.css                ← Built stylesheet (git-ignored)
├── tests/
│   ├── test-scanner.php
│   ├── test-indexer.php
│   ├── test-rest-manifest.php
│   └── test-shortcode.php
└── languages/
    └── .gitkeep
```

---

## License

GPL-3.0-or-later — see the root [`LICENSE`](../../LICENSE) file.
