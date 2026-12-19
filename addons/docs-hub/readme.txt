=== NV oOS Docs Hub ===
Contributors: vsamtani
Tags: documentation, markdown, github
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.17.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Self-contained docs browser for WordPress. Publish Markdown you upload, or optionally import from public GitHub repos.

== Description ==

NV oOS Docs Hub discovers, indexes, and renders Markdown documentation in a
GitBook-style single-page app: sidebar navigation, content area, and a
per-page table of contents. Embed it anywhere on your WordPress site via a
shortcode or Gutenberg block.

Out of the box it publishes documentation you upload yourself: drop
Markdown (`.md`) or text (`.txt`) files into
`wp-content/uploads/nvoos-docs-hub/content/` (subfolders become sections),
rebuild the index, and they appear in the browser. No remote services are
involved.

**Optional GitHub import (opt-in, off by default).** Enable *Remote
Repositories* in the settings to import Markdown from **any public GitHub
repository** — no GitHub account required. This is a documentation-import
service: the plugin fetches files server-side, over HTTPS, and only from
`api.github.com` and `raw.githubusercontent.com`, then stores them in a
local cache on your server. No requests are made unless you enable the
setting, configure a repository, and trigger a rebuild. All scripts,
styles, fonts, and images are bundled locally — nothing is loaded from a
remote server. See **External Services** below for the full disclosure.

**Key features:**

* Publish Markdown uploaded to `wp-content/uploads/nvoos-docs-hub/content/` — zero configuration, zero remote calls
* Optional import from public GitHub repositories with per-repo file/folder selection
* Full-body, heading-aware search with phrases, prefixes, bounded typo tolerance, synonyms and boosts, highlighted snippets, source/tag/type filters and a dedicated results page — plus FlexSearch client-side fallback
* GitHub Flavored Markdown: tables, task lists, fenced code blocks
* Custom `:::note`, `:::tip`, `:::warning`, `:::danger` callout blocks
* Syntax-highlighted code blocks, last-modified dates, and "Edit on GitHub" links
* Broken-link detection with one-click fix suggestions (local sources)
* Frontmatter metadata: descriptions, tags, verification badges, reading time, sidebar titles and icons
* Nested, collapsible sidebar folder tree grouped by page path, with the active page's folders auto-expanded
* Read-access visibility: audience groups, drafts, hidden pages and per-user cache signatures
* Content quality linter: WP-CLI, admin REST endpoint and a settings-page summary
* Privacy-first, opt-in analytics: page views with human / agent / crawler classification, search queries and zero-result searches, search-click attribution and optional AI answer metrics — no IP addresses, user agents, cookies or visitor identifiers stored
* Page, section and code feedback widgets with accessible controls, optional comments and an optional email field; agent feedback through the Docs MCP server
* Optional AI documentation assistant (off by default): an "Ask AI" drawer, `[nvoos_docs_assistant]` shortcode and `nvoos/docs-assistant` block that answer only from your published docs with numbered source citations, starter questions, page/selection context, support routing, rate limits and thumbs feedback — uses the NV oOS provider router when active, or your own OpenAI-compatible, Anthropic, Gemini or Ollama provider (API key stored server-side, never sent to the browser)
* Opt-in Docs Editor (off by default): edit Markdown and frontmatter in wp-admin with live content lint, sanitized preview, drafts and publishing, revisions with diff and restore, rename with automatic alias redirects, and the WordPress media library — images can also live next to your Markdown and are served safely from `/{base}/_assets/` (SVG and executable files rejected, 5 MB cap)
* Optional GitHub PR authoring (off by default): propose edits to pages imported from GitHub repositories as pull requests from the Docs Editor using your own write-scoped GitHub token (stored server-side; never merged automatically)
* Docs Hub Insights screen (Settings → Docs Hub Insights) with Traffic, Search, Feedback and Content health tabs, date-range filters and CSV export
* Content health audit: verification expiry, stale-page detection, unowned pages, broken links and lint counts, plus `wp nvoos-docs audit / verify / stats`
* WordPress privacy tools integration: suggested privacy policy content plus personal-data exporter and eraser for feedback
* Viewport-locked app shell (default) with bounded, legacy auto and optional Focus mode
* Localized SPA interface via a server-built string map
* Light and dark themes with CSS custom properties, plus optional design-system token mapping
* Agent-ready endpoints: `llms.txt` directory, `llms-full.txt`, per-page Markdown export with `Link` headers, and a `skill.md` capability summary
* Pretty page URLs (route mode, on by default for fresh installs): each page served at `/{base}/{slug}` as a self-contained HTML document with server-rendered content, SEO metadata, canonical URLs, Open Graph/Twitter cards, schema.org JSON-LD, `Accept: text/markdown` negotiation, ETag/304 caching and `Link` headers; a noindex search route at `/{base}/search`; frontmatter `aliases` and automatic rename-history 301 redirects
* Canonical WordPress sitemap entries for documentation pages when route mode is enabled (never hash fragments)
* Built-in read-only Docs MCP server (`POST /mcp`, JSON-RPC 2.0) with `search`, `read_page`, `list_pages` and `submit_feedback` tools, plus `/.well-known/mcp*` discovery documents and server cards
* "Connect AI" header menu with copy MCP URL / install command and llms.txt / Markdown links
* Rate-limited, visibility-aware agent endpoints (rate limits use a salted IP hash; no raw IP addresses stored)
* Two-layer cache (filesystem + WordPress transients)
* Async chunked rebuilds with a live progress panel — no more long single-request builds
* WP-CLI support: `wp nvoos-docs rebuild / clear / status / lint / audit / verify / stats`
* Nightly cron rebuild; also triggered on plugin activate/deactivate
* Indexed pages included in the WordPress sitemap
* `[nvoos_docs]` shortcode and `nvoos/docs-hub` Gutenberg block

**Optional NV oOS integration.** If the NV oOS base plugin
(https://github.com/nvdigitalsolutions/mcp-ai-wpoos) is active, the addon
additionally auto-discovers the `docs/` folders of the base plugin and every
installed addon, and surfaces rebuild progress in the base plugin's cron-status
drawer.

== Installation ==

1. Upload the `nvoos-docs-hub` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** admin screen.
3. Add your Markdown files to `wp-content/uploads/nvoos-docs-hub/content/` (created automatically), go to **Settings → NV oOS Docs Hub**, and click **Rebuild Index**.
4. Add `[nvoos_docs]` to any page to display the documentation browser.

To import documentation from a public GitHub repository instead, go to
**Settings → NV oOS Docs Hub → Remote Repositories**, enable the setting,
and add your repositories.

To also index local NV oOS documentation, activate the NV oOS base plugin and
enable the `base`, `addons`, or `root` sources under **Settings → NV oOS Docs
Hub → Advanced — local filesystem (legacy)**.

== Shortcode ==

    [nvoos_docs section="base" theme="light" search="1" sidebar="1" layout="locked"]

Attributes:

* `section` – Filter to one source: `base`, `addons`, or an addon slug.
* `theme` – `light`, `dark`, or `auto` (follows OS preference).
* `search` – Set to `0` to disable the search box.
* `sidebar` – Set to `0` to hide the left sidebar.
* `home` – Slug of the default landing page.
* `layout` – App-shell layout: `locked` (default; the browser fills the viewport and only its panes scroll), `bounded` (a fixed-height embedded shell), or `auto` (page-scrolling legacy behaviour).
* `height` – Optional height for the `bounded` layout, in `px`, `vh`, `dvh`, `svh`, or `rem` (for example `height="640px"` or `height="70vh"`).
* `fullscreen` – Set to `1` to show a Focus mode toggle in the header that expands the browser over the whole viewport.

== WP-CLI ==

    wp nvoos-docs rebuild            # Chunked rebuild (default, runs across WP-Cron ticks)
    wp nvoos-docs rebuild --sync     # Inline rebuild in a single request (legacy)
    wp nvoos-docs sync               # Back-compat alias for --sync
    wp nvoos-docs rebuild --resume   # Resume a stalled or failed rebuild
    wp nvoos-docs rebuild --cancel   # Cancel an in-flight rebuild
    wp nvoos-docs clear              # Clear all cached data
    wp nvoos-docs status             # Show index statistics and rebuild phase
    wp nvoos-docs lint               # Audit the indexed docs for frontmatter/structure issues
    wp nvoos-docs lint --format=json # Machine-readable lint report
    wp nvoos-docs lint --strict      # Exit non-zero when warnings are found
    wp nvoos-docs audit              # Content health: expired, stale, unowned, broken links, lint
    wp nvoos-docs audit --format=json
    wp nvoos-docs verify <slug>      # Stamp frontmatter verification (default 90 days)
    wp nvoos-docs verify <slug> --days=30 --status=verified
    wp nvoos-docs verify <slug> --no-verify
    wp nvoos-docs stats              # Privacy-first traffic/search feedback summary
    wp nvoos-docs stats --days=30 --format=json

== Frequently Asked Questions ==

= Does this plugin require the NV oOS base plugin? =

No. Out of the box it publishes Markdown files from
`wp-content/uploads/nvoos-docs-hub/content/`. If the NV oOS base plugin is
active, additional local sources (the base plugin's `docs/` folder and
installed addons) are discovered automatically.

= Can I index docs from a GitHub repository? =

Yes. First enable **Remote Repositories** under **Settings → NV oOS Docs
Hub**, then add a repository and either index the whole repository,
restrict it to a folder prefix, or use the "Browse files in repo…" picker
to select individual files and folders.

= Which file types are indexed? =

Only `.md` and `.txt` files up to 2 MB in size (local sources) or 4 MB (remote
sources).

= How do I exclude specific files? =

Use the `nvoos_docs_hub_excluded_globs` filter to return an array of glob
patterns (relative to each source root) that should be excluded. To keep a
single page out of search while leaving it browseable, add `searchable:
false` to its YAML frontmatter.

= How does search work? =

On every rebuild the plugin builds a schema v2 search bundle. Pages are split
into plain-text chunks at `##` / `###` headings (code fences stay atomic, 600
characters per chunk by default, capped at 200 chunks per page and 8 MB per
index). The engine matches exact terms, prefixes (`depl` matches deploy),
quoted phrases (`"deploy the plugin"`) and — for terms of four or more
characters — bounded typos at edit distance 1–2.

Frontmatter tunes relevance: `boost` (0.1–10 multiplier), `keywords`
(weighted like tags), `description` and `title` (highest weight). Add synonyms
under **Settings → NV oOS Docs Hub → Search** with one `term => synonym1,
synonym2` rule per line, and override weights or stopwords with the search
filters listed under Filters & Actions. Results include highlighted snippets
and can be filtered by source, tag and type on the search results page
(`#/search?q=…`).

= Can I restrict public access to the docs? =

Yes. Use the `nvoos_docs_hub_can_read_section` filter. Return a `WP_Error` or
`false` to block unauthenticated REST access. You can also restrict at the
shortcode level with the `nvoos_docs_hub_can_render` filter. Alternatively,
turn off **Allow Public (Guest) Access** in the settings to require a
WordPress login for all docs.

= Does this plugin expose documentation to AI agents? =

Yes. When enabled, the plugin serves an `llms.txt` directory, a
`llms-full.txt` full-text file, per-page Markdown files, a `skill.md`
capability summary, MCP discovery documents (`/.well-known/mcp*`) and a
read-only Docs MCP server at `POST /mcp` (JSON-RPC 2.0). The Docs MCP
tools are `search`, `read_page`, `list_pages` and `submit_feedback`. All
of these endpoints are generated locally by your WordPress site.

= How do I connect an AI client to my docs? =

Open the **Connect AI** menu in the documentation header to copy the MCP
server URL or the install command (`claude mcp add --transport http
nvoos-docs <mcp-url>`), or copy the URL from **Settings → NV oOS Docs
Hub**. Any MCP-compatible client can connect using HTTP transport. With
plain permalinks, the REST fallback `/wp-json/nvoos-docs/v1/mcp` always
works. See `docs/agent-ready.md` for the complete endpoint and tool
reference.

= Are agent endpoint requests sent to any external service? =

No. `llms.txt`, `llms-full.txt`, Markdown export, `skill.md`, the MCP
server and the discovery documents are all built and served by your
WordPress site and make no outbound requests. Agent feedback is stored in
your local database table (`{prefix}nvoos_docs_feedback`).

= Are the agent endpoints rate limited? =

Yes. Requests are limited per salted client-IP hash and per site using
WordPress transients (MCP: 60/min per IP and 600/min per site; events:
60/min per IP; feedback: 20/min per IP and 300/min per site; routes:
120/min per IP). Over-limit requests return HTTP 429 with a `Retry-After`
header. Limits can be adjusted with the `nvoos_docs_hub_rate_limits`
filter.

= How is the cache invalidated? =

Automatically when any plugin is activated or deactivated, after NV oOS plugin
updates, on a nightly scheduled cron job, and via a version-mismatch guard that
rebuilds when the installed plugin versions no longer match the cached index.
You can also rebuild manually from the settings page, via WP-CLI, or via the
REST API (requires `manage_options`).

= What analytics data does the plugin collect? =

Analytics are **disabled by default** and opt-in. When enabled, the plugin
stores privacy-friendly event records: the page slug or search query, the
event type (page view, search, search click, agent read), a coarse traffic
class (human, agent, crawler or unknown), and a timestamp. No IP addresses,
user-agent strings, cookies or persistent visitor identifiers are stored.
Visitors who send `Sec-GPC: 1` or `DNT: 1` are not tracked.

= Is feedback anonymous? =

By default yes: feedback stores the page slug, kind, rating and optional
comment, with no account or identity. The site owner can optionally enable
an email field (off by default) so the documentation team can follow up.
Agent feedback submitted through the Docs MCP server is stored in the same
table with `source_class = agent`.

= How long is analytics data kept? =

The retention period is configurable under **Settings → NV oOS Docs Hub →
Analytics & Feedback** (default 90 days, maximum 365). A daily scheduled
task deletes analytics events and daily counters older than the retention
window. Feedback is kept until an administrator deletes it or the plugin is
uninstalled.

= How do I disable analytics or feedback? =

Leave **Enable analytics** and **Enable feedback** switched off (both are
off by default), or turn them off at any time in the settings. The
Analytics & Feedback section also lets you choose which feedback widgets
appear (page always; section and code optional) and whether to collect an
optional email.

= Do documentation pages have their own URLs for search engines? =

Yes. Enable **Pretty URLs (Route Mode)** under Settings → NV oOS Docs Hub → Routing & SEO (on by default for fresh installs) and every public page is served at `/{base}/{slug}` (default `/docs/{slug}`) as a complete HTML document with server-rendered content, title, description, canonical link, robots, Open Graph/Twitter tags and schema.org JSON-LD. The WordPress sitemap then lists the canonical route URLs (and never lists hash fragments). Old URLs keep working through frontmatter `aliases` and recorded slug renames (301 redirects). Sending `Accept: text/markdown` to a page URL returns its Markdown export. Hash routes, the shortcode, the block and the embed modes are unaffected.

= How does the AI assistant work? =

It is an **opt-in** feature, off by default. When enabled under **Settings → NV oOS Docs Hub → AI Assistant**, visitors see an **Ask AI** button in the docs header (and an **Ask about this page** action that adds the current page and any selected text as context). The plugin searches your indexed documentation, sends the most relevant excerpts to the configured AI provider, and returns a concise answer with numbered citations `[1]`, `[2]` linking to the source pages and a **Sources** list. If no relevant excerpt is found, the assistant says it could not find the answer and shows your support email/URL instead of guessing. Available as a drawer in the docs browser, or as the `[nvoos_docs_assistant]` shortcode / `nvoos/docs-assistant` block on any page.

= Which AI providers are supported? =

Two modes: **NV oOS provider** (selectable when the NV oOS base plugin is active — routes completions through the providers you already configured there, no extra key) and **Bring your own provider** — OpenAI-compatible (`openai_compat`, default `https://api.openai.com/v1`, also works with LM Studio/vLLM), Anthropic (`anthropic`), Google Gemini (`gemini`) and Ollama (`ollama`, default `http://127.0.0.1:11434`; local loopback may use HTTP, remote hosts must use HTTPS). The API key is stored server-side in a non-autoloaded option (or the `NVOOS_DOCS_HUB_ASSISTANT_KEY` constant in `wp-config.php`) and is never sent to the browser. See **External Services** for the hosts contacted.

= What data is sent to the AI provider? =

Only when the assistant is enabled and a visitor asks a question: the question text, the current page title and slug (if asked from a page), the documentation excerpts retrieved from pages that visitor is allowed to see, optional selected text, and up to the last 6 turns of the conversation (truncated). No IP addresses, user agents, cookies, visitor identifiers or account details are sent. Pages a visitor cannot read (drafts, hidden, audience-restricted, `.context`) are never included in the excerpts.

= Are assistant questions stored? =

By default **no**. When analytics are enabled the plugin stores an aggregate `ai_answer` event (refusal flag, token count, model, cited page slugs) — never the question text. An administrator can opt in to **Store assistant questions** (truncated to 200 characters in the local events table) to review unanswered questions in the Insights screen. Thumbs up/down feedback is stored in the feedback table with kind `ai` only when feedback is enabled. Conversation history lives in the browser tab's memory and is never persisted.

= Is the assistant rate limited? =

Yes. `POST /assistant/ask` is limited to 20 requests per minute per salted client-IP hash and 120 per minute per site (adjustable with the `nvoos_docs_hub_assistant_rate_limit` filter), plus an optional daily request cap set by the administrator. Over-limit requests return HTTP 429 with a `Retry-After` header; the drawer shows a friendly wait message. A hard timeout (default 30 s) and a 256 KB response-size cap apply to every provider call.

= How do I edit docs in wp-admin? =

Enable **Settings → NV oOS Docs Hub → Docs Editor** (off by default), then open **Settings → Docs Editor**. Pick a page from the searchable list (or click **New page**), edit the frontmatter fields and Markdown body, check the live lint panel, optionally toggle **Preview**, then choose **Save draft** or **Publish**. Only pages from the uploads content folder can be saved directly — repository and add-on pages stay read-only; pages imported from GitHub repositories can be proposed as pull requests when GitHub PR authoring is enabled. Saving enqueues a rebuild and the toolbar shows Queued → Building → Published.

= Who can use the Docs Editor? =

Users with the `nvoos_docs_edit` capability (mapped to `manage_options`, so administrators by default). Map it to another capability such as `edit_others_posts` with the `nvoos_docs_hub_edit_capability` filter. Image uploads also require the core `upload_files` capability. Docs pages show editors an **Edit this page** link that opens the editor with that page loaded.

= How do drafts work? =

**Save draft** writes `status: draft` to the page's frontmatter; **Publish** sets `status: published`. Drafts are hidden from public visitors (and search, sitemap, llms.txt and MCP) by the existing visibility rules — they can still be previewed in the docs browser by users who can edit. No content is deleted when an item is unpublished this way.

= How do revisions and restore work? =

Every update, rename and restore first saves a snapshot of the page (Markdown + frontmatter and a small metadata sidecar) under `wp-content/uploads/nvoos-docs-hub/revisions/`, keeping the newest 20 per page (`revisions_max`, 1–100). In the editor, **View changes** shows a line diff against the current content; **Restore** copies that revision back after snapshotting the current content first. Revisions and the audit log are removed on uninstall.

= How do I add images to a docs page? =

Upload images through **Insert media** in the editor — `png`, `jpg`, `webp`, `gif` and `avif` up to 5 MB are accepted; SVG and executable files are rejected. Use content-relative paths (`images/setup.png`, `./diagram.png`) to keep images next to the Markdown; the plugin serves them through the guarded `/{base}/_assets/` route and rewrites relative image sources in both the pre-rendered HTML and the interactive docs browser. Absolute URLs also work.

= How does GitHub PR authoring work? =

It is an optional feature, off by default. Enable **GitHub PR Authoring** under **Settings → NV oOS Docs Hub** and save a GitHub token with write access to repository Contents and Pull requests (fine-grained token: Contents and Pull requests read/write; classic token: `repo` scope) — or define the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant in `wp-config.php`. Pages imported from GitHub repositories then appear in the Docs Editor with a **GitHub PR** badge. Edit the page and click **Propose change**; after you confirm, the plugin creates a branch (`nvoos-docs-…`), commits the updated Markdown file and opens a pull request against the repository's configured branch (or its default branch). Pull requests are never merged automatically — a maintainer reviews and merges it on GitHub. Uploaded pages cannot be proposed (they are saved directly), and repository, add-on and `.context` pages remain read-only.

== Privacy ==

Documentation analytics and feedback are optional, opt-in features that are
disabled by default. When enabled, analytics events store only the page
slug, search query, event type, coarse traffic class and timestamp in the
site's own database (`{prefix}nvoos_docs_events` and
`{prefix}nvoos_docs_daily`); no IP addresses, user-agent strings, cookies or
persistent identifiers are stored, and `Sec-GPC: 1` / `DNT: 1` requests are
skipped. Analytics data is pruned automatically after the configured
retention period (default 90 days).

Feedback is stored in `{prefix}nvoos_docs_feedback` with the page slug,
kind, rating and optional comment, plus an optional email address only when
the site owner enables the feedback email option. The plugin registers
suggested privacy policy content and a WordPress personal-data exporter and
eraser for feedback. Analytics and feedback stay on your server — nothing
is sent to NV Digital Solutions, and uninstalling the plugin removes the
tables, options and scheduled tasks.

**AI assistant (optional, off by default).** When an administrator enables
the assistant, the plugin records a local `ai_answer` analytics event
(refusal flag, token count, model, cited page slugs) and, when feedback is
enabled, thumbs feedback with kind `ai`. The question text is **not**
stored by default; an administrator can opt in to store it (truncated to
200 characters) in the local events table to review unanswered questions.
Conversation history lives in the browser tab's memory only. The
assistant sends the question, page context and retrieved excerpts to the
AI provider the administrator configures — see **External Services** for
the hosts and data involved. No IP addresses, cookies or visitor
identifiers are stored or sent.

**Docs Editor (optional, off by default).** When a site administrator
enables the editor, the plugin keeps a bounded edit audit log in the
non-autoloaded option `nvoos_docs_hub_edit_log` (last 200 entries). Each
entry records the WordPress user ID, page slug, action (create, update,
rename, restore or propose), an optional change summary and a timestamp;
for GitHub pull-request proposals it also records the branch name and pull
request URL, never page content. The log is shown only on the
capability-gated editor screen, exported and anonymised (user link
removed) through the WordPress personal-data tools, and deleted on
uninstall. Page revisions (Markdown and a small metadata sidecar) are
stored under `uploads/nvoos-docs-hub/revisions/` and removed on uninstall.
When GitHub PR authoring is enabled, the write-scoped GitHub token is
stored separately in a non-autoloaded option (`nvoos_docs_hub_github_write_token`)
or the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant, is never sent to the
browser, and is deleted on uninstall.

== Source Code ==

The complete, human-readable source code for this plugin — including the
TypeScript/React source for the bundled `assets/dist/docs-hub.js` bundle — is
publicly available in the plugin's GitHub repository:

https://github.com/nvdigitalsolutions/nvoos-docs-hub

The frontend bundle is generated from the `src/` directory with esbuild:

1. `npm install` — installs the frontend dependencies (React, esbuild, etc.).
2. `npm run build` — runs `node esbuild.config.js --prod` and writes the
   minified `assets/dist/docs-hub.js` and `assets/dist/docs-hub.css`.

The repository also contains the WordPress.org packaging and CI pipeline
(`.github/workflows/`, `bin/`), the PHPUnit test suite (`tests/`), and the
`.wordpress-org/` listing assets.

== Third-Party Libraries ==

The bundled `assets/dist/docs-hub.js` frontend is built from TypeScript/React
sources in the public repository and includes the following open-source
libraries (all GPL-compatible licenses; MIT unless noted):

* React and React DOM (MIT) — https://react.dev
* React Markdown (MIT) — https://github.com/remarkjs/react-markdown
* React Router (MIT) — https://reactrouter.com
* FlexSearch (Apache-2.0) — https://github.com/nextapps-de/flexsearch
* Lowlight and highlight.js language grammars (MIT / BSD-3-Clause)
* The unified/remark/rehype ecosystem: remark-gfm, remark-directive,
  remark-frontmatter, rehype-slug, rehype-autolink-headings,
  rehype-highlight, unist-util-visit (MIT) and github-slugger (ISC)

Build and test tooling (esbuild, ESLint, TypeScript, Vitest) is not shipped
in the distribution ZIP. The complete dependency graph and its licenses are
listed in `package.json` and `package-lock.json` in the public repository.

== Screenshots ==

1. Settings — documentation index status and rebuild panel.
2. Settings — remote repositories with the GitHub file/folder tree picker.
3. Frontend `[nvoos_docs]` embed — sidebar, content, and table of contents.
4. Frontend `[nvoos_docs]` embed — full-text search.
5. Settings — Save button and the "Get NV oOS Complete" upsell card.

== External Services ==

The analytics, feedback, Insights dashboard, CSV export and content health
audit described above run entirely on your WordPress site and make **no
outbound requests**; all data is stored in your local database.

The agent-ready endpoints (`llms.txt`, `llms-full.txt`, Markdown export,
`skill.md`, the Docs MCP server and the `/.well-known/mcp*` discovery
documents) are served locally by your WordPress installation. They make
**no outbound requests** and send no data to any external service; agent
feedback is saved in your local database.

**Optional AI documentation assistant (disabled by default).** The assistant
makes outbound requests **only after** an administrator enables it under
**Settings → NV oOS Docs Hub → AI Assistant** (the default mode is *Off*).
When enabled and a visitor asks a question, the plugin sends the question,
the current page's title and slug, the documentation excerpts retrieved from
pages that visitor is allowed to see, any text the visitor selected on the
page, and up to the last 6 conversation turns (truncated) to the configured
AI provider. No IP addresses, user-agent strings, cookies, account details
or visitor identifiers are sent. The outbound request is made server-side,
with a timeout and a 256 KB response-size cap, and only to the host below
that matches the selected mode:

* **NV oOS provider mode** — uses the NV oOS base plugin
  (https://github.com/nvdigitalsolutions/mcp-ai-wpoos), already installed
  and configured on your site, to route the completion to the AI provider(s)
  *you* configured there. Those requests go to the provider(s) and hosts
  configured in NV oOS under its settings; this plugin adds no new service
  and requires no additional API key.
* **Bring your own provider mode** — requests go to the provider host you
  configure in the settings (defaults listed below). A custom HTTPS base URL
  may be entered for OpenAI-compatible servers such as LM Studio or vLLM;
  plain HTTP is only allowed for loopback hosts (`localhost`, `127.0.0.1`,
  `::1`) such as a local Ollama or LM Studio server.

* `api.openai.com` — OpenAI-compatible provider (default base
  `https://api.openai.com/v1`, default model `gpt-4o-mini`).
  Terms of Use: https://openai.com/policies/terms-of-use
  Privacy Policy: https://openai.com/policies/privacy-policy
* `api.anthropic.com` — Anthropic Messages API (default model
  `claude-3-5-haiku-latest`).
  Commercial Terms: https://www.anthropic.com/legal/commercial-terms
  Privacy Policy: https://www.anthropic.com/legal/privacy
* `generativelanguage.googleapis.com` — Google Gemini API (default model
  `gemini-2.0-flash`; the API key is sent in the `x-goog-api-key` header,
  never in the URL).
  Gemini API Terms: https://ai.google.dev/gemini-api/terms
  Privacy Policy: https://policies.google.com/privacy
* `127.0.0.1:11434` (default) or your configured HTTPS host — Ollama
  `/api/chat` endpoint (no API key required).
  Terms: https://ollama.com/legal/terms
  Privacy Policy: https://ollama.com/legal/privacy

**No account is required** for the bring-your-own-provider mode beyond the
account you already have with the chosen provider. The API key is stored
server-side in the WordPress options table (non-autoloaded option
`nvoos_docs_hub_assistant_key`, or the `NVOOS_DOCS_HUB_ASSISTANT_KEY`
constant in `wp-config.php`), is never sent to the browser, and is sent only
to the provider host as an authentication header. The plugin does not log
prompts or responses and sends no assistant data to NV Digital Solutions.

Assistant answers are generated from your published documentation and may
be inaccurate; the drawer shows a visible notice ("Answers are generated
from these docs; verify critical details."), refuses to answer when no
relevant excerpt is found, and is rate limited (default 20 requests per
minute per salted client-IP hash and 120 per minute per site, plus an
optional daily cap).

This plugin provides an optional **documentation-import service**, disabled
by default: remote requests happen only after an administrator enables
*Remote Repositories* in the settings, configures at least one repository,
and triggers a rebuild. When enabled, the plugin fetches Markdown files
from public GitHub repositories, stores them locally in the uploads cache,
and renders them in the documentation browser. Fetched content is cached
on your server, so visitors are served from the local cache, not from
GitHub.

All requests are made **server-side only, over HTTPS**, and only to the two
hosts listed below. Every request is restricted to these hosts (all other
hosts are rejected, including private and reserved IP addresses), carries a
bounded timeout and a 4 MB response-size cap, and only happens after an
administrator has enabled the Remote Repositories setting, configured a
repository, and a rebuild is triggered — manually, via WP-CLI, by the
nightly cron, or automatically when the cache is invalidated (a related
plugin is activated, deactivated, or updated).
No requests are made unless the Remote Repositories setting is enabled and
a repository is configured.

**No account is required** for public repositories. An optional GitHub
personal access token can be saved in the settings to raise GitHub's API
rate limits; it is stored server-side and sent only to the two hosts below.

* `api.github.com` — repository and tree metadata used by the file/folder
  picker and the indexer.
* `raw.githubusercontent.com` — raw Markdown file content fetched during
  index rebuilds.

The plugin does not send any personal data to these services — it only
fetches the public repository content exactly as GitHub serves it. Rendered
documentation pages display the repository content as authored, which may
include links and images pointing at `github.com`,
`raw.githubusercontent.com`, or `user-images.githubusercontent.com`; those
are loaded by the visitor's browser directly from the source repository,
not through the plugin or your server.

GitHub Terms of Service:
https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
GitHub Privacy Statement:
https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

**Optional GitHub PR authoring (disabled by default, added in 0.13.0).**
The Docs Editor can propose edits to pages imported from remote GitHub
repositories by opening a pull request. Requests happen **only after** an
administrator enables *GitHub PR Authoring* under **Settings → NV oOS Docs
Hub**, saves a write-scoped GitHub personal access token, and an editor
clicks **Propose change** and confirms the dialog. Every request is made
server-side over HTTPS and goes only to `api.github.com` — reading the
repository metadata and file SHA, creating a branch, committing the
updated Markdown file and opening the pull request on the configured
repository. Pull requests are never merged automatically. The page's
Markdown content and the editor's optional change summary are sent to
GitHub as part of the commit and pull request. The token is stored in a
non-autoloaded option (`nvoos_docs_hub_github_write_token`) or the
`NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant in `wp-config.php`, is never
sent to the browser, and is sent only to `api.github.com` in an
`Authorization` header. No data is sent to NV Digital Solutions. GitHub
Terms of Service and Privacy Statement: see the links above.

This plugin also offers an **optional, opt-in checkout for the NV oOS
Complete bundle** — the full NV oOS plugin (base + Pro), which is a
separate plugin sold off-directory by NV Digital Unlocked LLC (the seller
of record, under license from NV Digital Solutions). The checkout opens
**only when an administrator clicks "Get NV oOS Complete"** on this
plugin's own settings page; nothing runs in the background and the free
plugin is complete without it. No Stripe keys ship in this plugin — the
vendor's own checkout server creates and verifies payments, and Stripe.js
is loaded from `js.stripe.com` only when the purchase modal opens.

All checkout requests are **user-initiated, server-side only, over
HTTPS**, and only to:

* `nvdigitalsolutions.com` — the vendor checkout API
  (`/wp-json/nvoos-checkout/v1/`): creates the Stripe payment session and
  verifies the completed payment, issuing the license key and a signed,
  expiring download URL. Sent: product name, site URL, Stripe payment
  intent ID, buyer email, buyer country, Terms-consent timestamp.
* `js.stripe.com` — Stripe's payment form (loaded by the browser when the
  modal opens). Card details are entered in Stripe's own iframe; this
  plugin never sees them.
* `github.com` — only an HTTPS download of the purchased ZIP (a signed
  vendor URL, or the public release asset fallback); no data sent.

Purchases require explicit agreement to the Terms of Service and Refund
Policy (consent timestamp recorded with the purchase) and a buyer email
address for the receipt. The Terms of Service and Refund Policy for the
vendor service are published at https://nvdigitalsolutions.com/terms-of-service
and https://nvdigitalsolutions.com/refund-policy.

== Changelog ==

= 0.17.0 =

Design system integration and branding.

* Brand identity (logo light/dark, name, tagline, favicon, OG image, accent) is resolved from the NV oOS Design System Brand Kit and Docs Hub settings via the new `nvoos_docs_hub_brand` filter, and shipped to the SPA.
* Branded header (logo + wordmark link, light/dark logo swap), branded footer, and accent override.
* Expanded Design System token bridge (status colours, typography, spacing, radius, shadows, focus ring, motion) with literal fallbacks, plus a forced high-contrast block.
* Docs Hub settings/SEO/header now agree on the brand (single resolution chain).

= 0.16.0 =
* Added: filter `nvoos_docs_hub_broken_link_out_of_scope` — return `true` to keep links that point outside the indexed docs tree (for example `../CHANGELOG.md`, `../.context/*`, or excluded `docs/history/*` snapshots) out of the broken-links report and manifest count. Receives `$out_of_scope, $href_path, $relative_path, $href`. Default unchanged.
* Tests: indexer broken-link scope coverage added.

= 0.15.0 =
* Changed: plain-text (`.txt`) pages are no longer linted with Markdown rules — `missing_title`, `multiple_h1`, `heading_hierarchy_skip`, `unlabeled_code_fence`, `image_missing_alt`, `broken_anchor`, image asset checks and frontmatter parse errors are skipped for `.txt` files (ASCII diagrams, narration scripts and config files).
* Changed: `missing_description` now accepts the manifest-resolved description (frontmatter or the opening-paragraph excerpt derived by the indexer), including unsaved Docs Editor previews.
* Added: filter `nvoos_docs_hub_default_owner` — supplies a default owner for pages without a frontmatter `owner`; applied by the indexer (stored on the manifest entry and counted by the audit) and the lint engine (clears `missing_owner`). Receives `$owner, $slug, $relative_path`.
* Added: filter `nvoos_docs_hub_lint_max_words` — adjusts the `page_too_long` word limit (default 5,000) per page; return `0` to disable. Receives `$max_words, $slug, $relative_path`.
* Added: filter `nvoos_docs_hub_lint_search_truncation_warning` — return `false` to acknowledge an expected search-bundle truncation and omit the `search_index_truncated` manifest lint warning (the bundle `truncated` flag and `nvoos_docs_hub_search_index_truncated` action are unchanged).
* Fixed: in-page anchor detection now ignores inline code spans, so prose such as `](#...)` no longer produces false `broken_anchor` warnings.
* Tests: lint engine, indexer/owner filter and Docs Editor preview lint coverage updated.

= 0.14.0 =
* Changed: the documentation sidebar is now a nested, collapsible folder tree — page slugs are grouped into folders (e.g. Features → AI Providers → Gemini → Overview) with prettified labels, root-level pages listed first, folders sorted before pages, and folders collapsed until opened. Folders that contain the current page auto-expand, so deep pages stay discoverable while large doc sets stay scannable.
* Added: accessible folder toggle buttons (`aria-expanded`, focus-visible outline, decorative caret hidden from screen readers) and folder-tree styles in the SPA stylesheet.
* Tests: new sidebar folder-tree test suite; navigation and router-mode tests updated to expand the Features folder before selecting nested pages.

= 0.13.0 =
* Added: optional **GitHub PR authoring** (off by default) — editors can propose changes to documentation pages imported from GitHub repositories as pull requests: the plugin creates a branch, commits the updated Markdown file through the GitHub Contents API and opens a pull request against the repository's configured branch (or its default branch). Pull requests are never merged automatically.
* Added: **Settings → NV oOS Docs Hub → GitHub PR Authoring** section — an opt-in toggle (`github_pr_mode_enabled`) and a write-scoped GitHub token field stored separately in the non-autoloaded option `nvoos_docs_hub_github_write_token` or the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant (constant wins). The token is masked to the last 4 characters, never sent to the browser, never included in settings arrays, errors or logs, cleared with a checkbox and deleted on uninstall.
* Added: `NV_oOS_Docs_Hub_GitHub_PR` (`includes/class-nvoos-docs-hub-github-pr.php`) — fixed `https://api.github.com` host allowlist, HTTPS-only validation, `wp_safe_remote_request()` with no cookies, redirects disabled, 20 s timeout and 1 MB response cap; branch name generation (`nvoos-docs-{slug}-{UTC timestamp}`) and sanitization; repository path sanitization; sanitized error mapping (`github_auth`, `github_forbidden`, `github_rate_limited` with `Retry-After`/reset seconds, `github_not_found`, `branch_exists`, `github_unprocessable`, `github_unavailable`, `github_timeout`, `github_unreachable`, `github_malformed`, `file_not_found`) with token redaction.
* Added: editor REST route `POST /editor/propose` (requires the editor enabled, `nvoos_docs_edit`, a `wp_rest` nonce, PR authoring enabled with a token, and an explicit `confirm` flag; returns the PR URL, number, branch, base and lint). `GET /editor/pages` now includes remote pages (`propose: true`, `editable: false`, `remote` metadata) and a `github_pr` status block when PR authoring is available; `GET /editor/page` returns remote pages read-only for proposing.
* Added: Docs Editor UI for remote pages — **GitHub PR** badge in the page list, a remote-page notice, the **Propose change** button (replacing Publish / Save draft / Insert media / Rename, which stay hidden for remote pages) with an explicit confirmation dialog, and a result notice linking to the opened pull request.
* Added: edit audit log records a `propose` action with the branch name and pull request URL; the WordPress privacy exporter includes the new action label, Branch and Pull request fields; `uninstall.php` deletes the GitHub write token option.
* Changed: remote repository manifest entries now carry `repo_owner`, `repo_name`, `repo_ref` and `repo_path` (the importer records `repo_path`) so PR authoring can target the exact repository file. `== External Services ==` and the Privacy section describe the optional GitHub write flow.
* Docs: `docs/editor.md` documents GitHub PR authoring (settings, token storage and scopes, flow, REST, error codes, limitations); readme Features, FAQ, Privacy and External Services updated.

= 0.12.0 =
* Added: opt-in **Docs Editor** (off by default) — edit Markdown and frontmatter in wp-admin with a searchable page list, Markdown textarea, labelled frontmatter form (title, description, slug, order, status, type, tags, keywords, audience, owner, verification, hidden/noindex/searchable flags, boost, aliases), live content lint, sanitized preview, draft/publish saving, rename with alias redirects, revision history with diff and restore, and media library insertion. Enabled under Settings → NV oOS Docs Hub → Docs Editor; screen at Settings → Docs Editor.
* Added: safe document writer (`NV_oOS_Docs_Hub_Writer`) — containment inside the uploads content root with symlink checks on every path segment, no traversal or absolute paths, depth and length caps, 1 MB file cap, atomic temp-file + rename writes, deterministic YAML frontmatter serialization preserving unknown keys, and no-op detection. Editable sources are uploads-only by default (intersected hard allowlist); capability `nvoos_docs_edit` mapped through the `nvoos_docs_hub_edit_capability` filter (default `manage_options`).
* Added: revision store (`NV_oOS_Docs_Hub_Revisions`) — snapshot before every update/rename/restore, stored under `uploads/nvoos-docs-hub/revisions/` in a hashed per-slug folder with a JSON metadata sidecar (never page content), newest-first listing, bounded line-based diff and atomic restore; retention `revisions_max` (1–100, default 20) overridable via `nvoos_docs_hub_revisions_max`.
* Added: editor REST routes under `nvoos-docs/v1` — `GET /editor/pages`, `GET /editor/page`, `POST /editor/save`, `POST /editor/preview`, `GET /editor/revisions`, `GET /editor/diff`, `POST /editor/restore`, `POST /editor/rename` and `POST /editor/media`; each requires the editor enabled, `nvoos_docs_edit` and a `wp_rest` nonce; responses are `Cache-Control: no-store`; submitted frontmatter is recursively sanitized (depth ≤ 4, key/length caps) with enum validation for `status`, `type` and `verification.status`; preview HTML passes through the renderer's `wp_kses()` allowlist; saves run the linter and enqueue a rebuild.
* Added: admin editor screen with its own scoped CSS/JS — no inline scripts; `wp_enqueue_media()` only on that screen when the user can upload; settings-page assets are not loaded there.
* Added: media uploads (`NV_oOS_Docs_Hub_Media`) — allowlist `png`, `jpg`, `jpeg`, `webp`, `gif`, `avif` (SVG and executable files rejected with HTTP 415), 5 MB cap overridable via `nvoos_docs_hub_media_max_bytes`, MIME verification via `wp_check_filetype_and_ext()`, unique filenames, atomic writes and containment checks; content-relative images are served from `/{base}/_assets/{path}` (rewrite rule before page/Markdown rules, realpath containment, symlink rejection, no directory listings, ETag/Last-Modified/304, `X-Content-Type-Options: nosniff`, `Cache-Control: public, max-age=86400`) and are not indexed as pages.
* Added: relative image URL rewriting in both the PHP renderer (new `asset_base_url` argument) and the SPA (`resolveLocalAssetSrc`), with `loading="lazy"` and `decoding="async"` on docs images; new lint codes `unsupported_asset`, `missing_asset` and `oversized_asset` for content-relative images.
* Added: rebuild-on-publish — save, rename and restore enqueue the async chunked rebuild; the editor polls `GET /rebuild/status` and shows Queued → Building → Published; unchanged saves skip the rebuild.
* Added: **Edit this page** link for editors — server-gated config (`editor_enabled`, `can_edit`, `editor_url_template`) adds a one-click link to the admin editor for the current page; visitors and users without the capability keep the existing link and never receive an editor URL.
* Added: edit audit log (`NV_oOS_Docs_Hub_Edit_Log`) — bounded 200-entry ring buffer in the non-autoloaded option `nvoos_docs_hub_edit_log` recording user ID, slug, action, optional metadata and timestamp (page content is never stored); recent edits shown in the editor; suggested privacy policy content, personal-data exporter and anonymising eraser cover the log; uninstall removes the log and the revisions tree.
* Added: filters `nvoos_docs_hub_edit_capability`, `nvoos_docs_hub_editable_sources`, `nvoos_docs_hub_revisions_max`, `nvoos_docs_hub_media_max_bytes`, `nvoos_docs_hub_media_extensions` and `nvoos_docs_hub_asset_base_url`; docs at `docs/editor.md`; FAQs and Privacy updated.
* Changed: `uninstall.php` also removes the edit-log option and the revisions directory; `== External Services ==` is unchanged — the editor adds no outbound HTTP requests.
* Deferred: optional GitHub PR authoring mode (opening pull requests against remote repositories with a write token) is documented as future work in `docs/editor.md` and not included in 0.12.0.

= 0.11.0 =
* Added: opt-in AI documentation assistant (off by default) — grounded answers with numbered citations, starter questions, page and selected-text context, support routing when no answer is found, a visible "verify critical details" notice, per-IP/per-site rate limits and an optional daily request cap.
* Added: provider adapters for OpenAI-compatible (`openai_compat`, default `https://api.openai.com/v1`), Anthropic (`anthropic`), Google Gemini (`gemini`, API key sent in the `x-goog-api-key` header, never in the URL) and Ollama (`ollama`, loopback HTTP allowed, remote hosts must use HTTPS), plus an NV oOS provider adapter that routes through the base plugin's language model router when it is active. Every request uses a timeout, a 256 KB response cap, HTTPS validation and no cookies; auth, rate-limit, timeout and malformed-response errors map to `WP_Error` codes without echoing keys.
* Added: API key storage — non-autoloaded option `nvoos_docs_hub_assistant_key` or the `NVOOS_DOCS_HUB_ASSISTANT_KEY` constant (constant wins), masked to the last 4 characters in settings, never sent to the browser, never included in settings arrays or errors, cleared with a checkbox and removed on uninstall.
* Added: **Settings → NV oOS Docs Hub → AI Assistant** section — mode (off / NV oOS provider / bring your own provider), provider, model, base URL, API key, starter questions (up to 6 × 160 characters), support email and URL, max tokens (100–2000, default 700), daily request cap, timeout (5–120 s, default 30) and a capability-checked **Test connection** button backed by `POST /assistant/test`.
* Added: REST endpoints `POST /assistant/ask` (validation, 32 KB body cap, rate limit, `Cache-Control: no-store`, 429 with `Retry-After`), `POST /assistant/test` (admin + nonce) and `POST /assistant/feedback` (thumbs up/down recorded as an `ai_feedback` event and feedback kind `ai`); `POST /feedback` now also accepts `kind=ai`.
* Added: retrieval and prompt guardrails — visible pages only, dedupe by slug + anchor, at most 2 excerpts per page, at most 8 excerpts, fallback to the current page's chunks, excerpt text neutralized against prompt-delimiter injection, and citations limited to the `[n]` references actually present in the answer.
* Added: frontend **Ask AI** drawer — accessible dialog (focus in, Tab trap, Escape close, focus return), starter chips, typing state, `[n]` citation links, Sources list, support links on refusals, thumbs feedback, **Ask about this page** with selected-text context, React-escaped plain-text answers, localized strings, mobile full-width layout and reduced-motion support; new `[nvoos_docs_assistant theme="auto" show_starters="1"]` shortcode and `nvoos/docs-assistant` block.
* Added: analytics and Insights — `ai_answer`, `ai_refusal`, `ai_tokens` and `ai_cited` events and daily metrics; new **Assistant** tab in Docs Hub Insights (answers, refusals, tokens, feedback up/down, satisfaction, top cited pages, recent refusals and feedback) with `dataset=assistant` CSV export. Question text is not stored by default; the optional `analytics_store_questions` setting stores a truncated question (200 characters) for reviewing unanswered questions.
* Added: filters `nvoos_docs_hub_assistant_system_prompt`, `nvoos_docs_hub_assistant_provider`, `nvoos_docs_hub_assistant_rate_limit`, `nvoos_docs_hub_assistant_nvoos_available`, `nvoos_docs_hub_assistant_nvoos_router` and `nvoos_docs_hub_assistant_nvoos_options`. Docs at `docs/assistant.md`; readme External Services and Privacy updated.
* Changed: the rate limiter adds an `assistant` bucket (20 requests per minute per salted IP hash, 120 per minute per site).

= 0.10.0 =
* Added: route mode (Pretty URLs) — each public documentation page is served at `/{base}/{slug}` as a self-contained HTML document with server-rendered, sanitized content (headings with github-slugger-compatible anchors, paragraphs, lists, GFM tables, fenced code blocks, blockquotes, inline formatting, links/images with protocol allowlist, task lists and `:::note|tip|warning|danger` callouts). The SPA hydrates over the pre-rendered article in browser mode; hash, shortcode, block and island modes are unchanged. Off by default for upgrades, on by default for fresh installs.
* Added: SEO head builder — title, meta description (frontmatter or excerpt capped at 155 characters), canonical link (frontmatter `canonical` override supported), robots (`noindex, follow` for hidden/noindex/draft/audience/context pages, `index, follow, max-image-preview:large` otherwise), Open Graph and Twitter cards, keywords and prev/next links.
* Added: schema.org JSON-LD `@graph` — Organization, WebSite, WebPage, BreadcrumbList and TechArticle nodes with stable `@id`s, ISO 8601 dates and author frontmatter `structuredData` entities (entries without `@type` are dropped). Omitted entirely for noindex pages.
* Added: canonical sitemap URLs — the WordPress sitemap provider now emits `/{base}/{slug}` route URLs with `lastmod` and excludes hidden/noindex/audience-restricted pages; when route mode is off the sitemap returns no documentation entries (no hash fragments).
* Added: redirects — frontmatter `aliases` (including legacy `redirect_from`) plus automatic slug rename history stored in `slug-history.json` (last 200 entries) return 301 to the current page URL or `.md` URL, with loop protection (max 2 hops) and visibility checks; `wp nvoos-docs redirects` lists the active map.
* Added: conditional GET and content negotiation — weak ETags with `If-None-Match` → 304 on HTML pages and the search route, `Vary: Accept`, `Link` headers (alternate Markdown + describedby llms.txt), and `Accept: text/markdown` on page URLs returns the Markdown export.
* Added: `/{base}/search` route — noindex HTML shell that boots the SPA search results page (with a `<noscript>` fallback form), excluded from sitemaps and JSON-LD.
* Added: Routing & SEO settings section — Pretty URLs toggle, default social image URL, organization name and logo URL; new filters `nvoos_docs_hub_route_document`, `nvoos_docs_hub_seo_title`, `nvoos_docs_hub_seo_title_separator`, `nvoos_docs_hub_seo_description`, `nvoos_docs_hub_seo_canonical`, `nvoos_docs_hub_seo_robots`, `nvoos_docs_hub_seo_head`, `nvoos_docs_hub_json_ld` and `nvoos_docs_hub_rendered_html_max_bytes`. Docs at `docs/routing-and-seo.md`; `docs/agent-ready.md` updated.
* Changed: the SPA supports `router: 'browser'` (BrowserRouter with the docs route base as basename) for route-mode pages and rewrites internal `.md` links to route URLs.

= 0.9.0 =
* Added: Search 2.0 index — schema v2 search bundle with heading-aware markdown chunking (`##`/`###` anchors, atomic code fences, 600-char chunks, 80-char merge threshold, 200 chunks/page cap), document-frequency statistics for IDF, an 8 MB size budget with deterministic truncation and a `search_index_truncated` lint warning, and graceful fallback for legacy v1 index rows.
* Added: search engine — field weights (title 10, keywords 6, description 5, headings 4, body 1), TF-IDF scoring with frontmatter `boost`, exact and prefix matches, quoted phrases, bounded typo tolerance (edit distance 1–2 for terms of 4+ characters, candidate vocabulary capped at 500), synonyms expanded at 0.7× weight, stopword filtering, best-chunk snippets with character-offset highlights, source/tag/type filters, pagination and deterministic ordering (title > heading/phrase > body).
* Added: REST `/search` accepts `offset`, `source`, `tag` and `type` (enum validated) and returns `{ results, total, query, limit, offset }` with a weak ETag and `If-None-Match` → 304 caching on public responses; results keep the legacy `excerpt` field (alias of `snippet`) and name `url`/`md_url`. MCP `search` now uses the same engine and accepts `offset`.
* Added: search results page (`#/search?q=…`) with highlighted snippets rendered as React text/marks (no HTML injection), source/type/tag filters populated from the manifest, 10-per-page pagination, empty/error/loading states, and a “See all N results” footer in the search combobox (WAI-ARIA combobox attributes, aria-activedescendant, keyboard navigation).
* Added: new **Search** settings section — maximum results (1–50, default 20), typo tolerance toggle, search results page toggle, and synonym rules (`term => a, b`); docs at `docs/search.md`; new filters `nvoos_docs_hub_search_weights`, `nvoos_docs_hub_search_stopwords`, `nvoos_docs_hub_search_synonyms`, `nvoos_docs_hub_search_fuzzy`, `nvoos_docs_hub_search_index_max_bytes`, `nvoos_docs_hub_search_chunks_per_page`, `nvoos_docs_hub_search_chunk_max_chars` and action `nvoos_docs_hub_search_index_truncated`.
* Changed: FlexSearch local fallback returns the same result shape as the server (`snippet`, `anchor`, `description`, `excerpt`); full-body search requires a rebuild to populate the v2 bundle.

= 0.8.0 =
* Added: privacy-first, opt-in analytics — `POST /events` ingestion (batched, rate-limited, 16 KB body cap, `Sec-GPC` / `DNT` respected), traffic classification (human / agent / crawler / unknown from request headers and user agent regexes, never storing the raw UA), write-time daily rollups, and automatic retention pruning (`analytics_retention_days`, default 90).
* Added: analytics event tables `{prefix}nvoos_docs_events` and `{prefix}nvoos_docs_daily` plus an upgraded feedback table (`dismissed_at`, `section_anchor`, `code_hash`, `page_url`, `source_class`, `status`) installed via `dbDelta` and removed on uninstall.
* Added: public feedback REST endpoints — `POST /feedback` (page/section/code/suggestion kinds, rating and/or comment, optional reason, honeypot, origin check, per-IP rate limit), `GET /feedback` (admin list with filters and pagination) and `POST /feedback/dismiss` (admin + nonce).
* Added: page, section and code feedback widgets in the docs SPA — accessible buttons, comment form, optional email (setting), sessionStorage dedupe, localized strings, disabled silently when feedback is off.
* Added: Docs Hub Insights admin screen (Settings → Docs Hub Insights) with Traffic, Search, Feedback and Content health tabs, date-range presets/filters, CSS bar tables, dismiss actions and `GET /insights/export` streaming CSV (formula-injection protected) for events, feedback and searches.
* Added: search and click logging — server-side search logging on the search endpoint and MCP `search` tool, client `search_click` / `page_view` events, and agent `page_read` events on Markdown, `llms.txt` and MCP reads.
* Added: content health audit and verification writer — `wp nvoos-docs audit [--format=json] [--strict]`, `verify <slug> [--days=N] [--status=…] [--no-verify]` (symlink-safe atomic frontmatter update, uploads source only by default), `stats [--days=N] [--format=json]`, daily `nvoos_docs_hub_audit_cron` and `nvoos_docs_hub_prune_events` tasks, and scoped expired-verification notices.
* Added: new **Analytics & Feedback** settings section (analytics toggle, retention days, feedback toggle, feedback types page/section/code, optional email collection). Both analytics and feedback are disabled by default.
* Added: WordPress privacy tools integration — suggested privacy policy content, personal-data exporter and eraser for feedback; readme Privacy section and `docs/analytics-privacy.md`.
* Changed: feedback rate limit is now 20/min per IP (300/min per site); analytics cache clearing and rate-limit resets use the WordPress transient API so persistent object caches stay consistent.

= 0.7.0 =
* Added: `llms.txt` directory and `llms-full.txt` full-text endpoints with ETag/304 and visibility-aware caching, plus pretty routes (`/llms.txt`, `/docs/llms.txt`, `/docs/{slug}.md`) and REST fallbacks.
* Added: per-page Markdown export (`/docs/{slug}.md`, `/wp-json/nvoos-docs/v1/pages/{slug}.md`) with frontmatter stripping, `Link` headers and an optional `?frontmatter=1` flag.
* Added: read-only Docs MCP server (`POST /mcp`, JSON-RPC 2.0) with `initialize`, `ping`, `tools/list` and `tools/call` for the `search`, `read_page`, `list_pages` and `submit_feedback` tools; includes JSON-RPC error semantics, body size limits and rate limiting.
* Added: `/.well-known/mcp`, `mcp.json`, `server-card.json` and `server-cards.json` discovery documents, plus a generated or override `skill.md` capability summary.
* Added: local feedback table (`{prefix}nvoos_docs_feedback`) with validated inserts, target normalization and uninstall cleanup.
* Added: "Connect AI" menu in the docs header with copy MCP URL, copy install command, view llms.txt and view current page as Markdown; all labels localized.
* Added: new settings for site title, route base, llms.txt, llms-full.txt (with size cap), skill.md and MCP server toggles; soft flush of rewrite rules only when the route set changes.
* Added: user-facing agent-ready reference in `docs/agent-ready.md`.

= 0.6.0 =
* Added: frontmatter v2 — descriptions, tags, keywords, content type, status, audience, owner, verification, sidebar titles/icons, aliases, related links, canonical URL, structured data, review interval and search boost now flow into the manifest, page payloads and search index. The SPA renders page descriptions, verification badges and reading time.
* Added: read-access visibility — audience groups, drafts, hidden pages and `.context` files are filtered per user on `/manifest`, `/pages/{slug}`, `/search` and the sitemap, with per-signature caches and correct public vs `private, no-store` cache headers.
* Added: content quality linter — `wp nvoos-docs lint [--format=json] [--strict]`, admin-only `GET /wp-json/nvoos-docs/v1/lint`, and a Content Quality card on the settings page backed by the manifest `lint_summary`.
* Added: viewport-locked app shell (default `layout="locked"`) with `bounded`, `auto` and optional `fullscreen` (Focus mode) shortcode/block attributes. Header, sidebar, content and TOC scroll independently, the page never scrolls behind the docs, the mobile drawer uses dynamic viewport units with safe-area padding, and print resets to flow layout.
* Added: localized SPA interface via a server-built string map (`NVOOS_DOCS_HUB.strings`, filterable with `nvoos_docs_hub_ui_strings`), with English source fallback.
* Added: design-system token bridge — verified NV Design System custom properties map into `--dh-*` tokens with local fallbacks; new `theme_source` setting (`auto`, `nds`, `plugin`) and `nvoos_docs_hub_theme_source` filter; dark palette unchanged.
* Added: new settings — Layout mode, Theme token source, Review interval (days) and Site description; new `layout`, `height` and `fullscreen` shortcode/block attributes and `nvoos_docs_hub_layout_top_offset` filter.
* Added: user-facing frontmatter reference in `docs/metadata-schema.md`.
* Changed: the frontend bundle now loads React and ReactDOM from WordPress's registered `react` and `react-dom` script handles instead of bundling its own copy, shrinking the script from ~215 KB to ~155 KB gzip and staying compatible with WordPress's React updates.

= 0.5.3 =
* Changed: settings saves and plugin updates no longer wipe the documentation index while the rebuild runs — the previous index keeps serving until the new build is promoted atomically, so a stalled background rebuild can never leave the docs empty.
* Fixed: standalone installs (base plugin not active) with WP-Cron disabled could stall the background rebuild — each settings save or admin visit now advances it.

= 0.5.2 =
* Added: optional "Get NV oOS Complete" upsell on the settings page (shown only while the Complete bundle is not active) with an in-dashboard Stripe checkout — payment sessions are created and verified by the vendor checkout service at `nvdigitalsolutions.com`; no Stripe keys ship in the plugin, and the purchase modal opens only on click.
* Added: after a purchase, the license key is stored locally and the bundle is offered for automatic install (manual ZIP download is always available); the installer refuses when another copy of NV oOS already exists.
* Added: admin-only `payments/session`, `payments/verify`, and `payments/health` REST routes under `/wp-json/nvoos-docs/v1/`, with per-user rate limiting.
* Added: new filters — `nvoos_docs_hub_checkout_*` (vendor URL, price, versions, legal URLs, EU country list).

= 0.5.1 =
* Changed: the uploads content folder moved from `wp-content/uploads/docs/` to `wp-content/uploads/nvoos-docs-hub/content/` — nested inside the plugin's slug-named uploads directory, per the WordPress.org plugin guidelines. Existing content is migrated automatically on activation or first admin visit.
* Added: automatic one-time migration of the pre-0.5.1 `wp-content/uploads/docs/` folder (best-effort, never overwrites existing files, symlinks are never followed).

= 0.5.0 =
* Added: local-first default — the plugin now publishes Markdown files dropped into `wp-content/uploads/docs/` out of the box, with zero remote calls.
* Added: "Enable Remote Repositories" opt-in setting (off by default). Remote GitHub import now requires enabling the setting, configuring a repository, and triggering a rebuild. Existing installs that already use remote repositories keep them enabled automatically.
* Security: the local-source scanner now resolves symlinks before its containment check, so a symlinked subfolder cannot leak files from outside the docs folder.
* Changed: remote import is gated server-side (scanner and file-picker endpoint) whenever the setting is off.

= 0.4.8 =
* Changed: the readme Description now explains the documentation-import service up front — the servers contacted (`api.github.com`, `raw.githubusercontent.com`), that no account is required, that requests happen only on administrator-configured rebuilds, and that no plugin assets are loaded remotely.
* Changed: the remote-repository fetcher's host allowlist and fetch code now reference the readme's External Services disclosure.

= 0.4.7 =
* Fixed: removed the "Tested up to" line from the plugin headers — it is declared only in the readme.
* Fixed: the daily rebuild cron is now scheduled on `init` instead of `plugins_loaded`, which prevented "translation loading triggered too early" notices on WordPress 6.7+ when other plugins register translated cron schedules.
* Changed: rebuild cron events are cleared when the plugin is deactivated, and deactivating the plugin no longer enqueues a rebuild that could never run.
* Changed: the readme now discloses the bundled third-party libraries and their licenses and lists every automatic rebuild trigger in the External Services section.

= 0.4.6 =
* Added: bundled GPLv3 license file (LICENSE) at the plugin root.

= 0.4.5 =
* Security: a symlinked cache directory can no longer redirect deletion — the uninstall routine removes only the link and leaves the external target untouched, and the cache class replaces a symlinked cache directory with a real one before writing.
* Changed: the External Services section now explains the documentation-import service, the servers it contacts, and that no account is required for public repositories.

= 0.4.4 =
* Security: search results and the WordPress sitemap no longer expose context-source (`.context/`) content to non-admin users.
* Security: GitHub personal access tokens are no longer localized into the settings-page scripts (they were stripped only on export before).
* Security: staged rebuilds no longer read or write live page transients, page transients are invalidated when the cache is promoted or cleared, and recursive cache deletion is hardened against symlink traversal.
* Changed: the base-plugin notice is scoped to the Docs Hub settings page, and the redundant `load_plugin_textdomain()` call was removed.
* Changed: readme now documents the public source repository and the frontend build steps; the bundled `docs-hub.js` and `docs-hub.css` carry source banners.

= 0.4.3 =
* Added: WordPress.org listing screenshots and a Playwright capture script (`bin/capture-nvoos-docs-hub-screenshots.js`).
* Added: WordPress.org submission preparation — External Services section in the readme, a translation template (languages/nvoos-docs-hub.pot), and a WordPress.org Plugin Check gate in CI.
* Changed: settings-page scripts moved to a static asset (no inline <script> blocks), text-domain consistency fix, dev files excluded from distribution ZIPs.
* Changed: readme tags trimmed to directory-standard tags.

= 0.4.2 =
* Fixed: clicking internal links on local pages left the SPA — links now resolve to `#/slug` hash routes with heading anchors preserved.
* Fixed: "On this page" TOC anchors now match rendered headings exactly (github-slugger parity verified across ~63,000 headings).
* Fixed: "Accept fix" suggestions now resolve targets relative to the source page and validate the resolved destination against plugin/content roots.
* Fixed: sync rebuilds (`wp nvoos-docs sync`, `POST /rebuild?sync=1`) now report an error when the atomic staging-cache swap fails.
* Fixed: skipped broken-link rows in the settings table now show the server-provided reason; remote-sourced rows explain they must be fixed upstream.

= 0.4.1 =
* Fixed: index went stale after in-place NV oOS plugin updates — cache now invalidates on the new `wp_mcp_ai_plugin_updated` action plus an `admin_init` version-mismatch guard.
* Fixed: broken-link detection on remote-only indexes no longer flags repo-relative links; fix suggestions are case-insensitive with clamped confidence.

= 0.4.0 =
* Fixed: "Unexpected token '<'" errors when page-caching plugins serve HTML for REST requests — clients now send `Accept: application/json` and validate the response content type.
* Fixed: non-404 page-load failures no longer masquerade as "404 Page Not Found"; they show a diagnostic error block.

= 0.3.9 =
* Fixed: fatal error during WordPress sitemap provider registration (now hooked into `wp_sitemaps_init`).
* Added: `fnmatch()` polyfill for Windows PHP environments.

= 0.3.8 =
* Added: syntax highlighting via `rehype-highlight` with a scoped light/dark theme.
* Added: last-modified footer date and "Edit on GitHub" links.
* Added: indexed docs pages included in the WordPress sitemap.
* Added: admin repo-picker script extracted to a static, CSP-friendly asset.

= 0.3.7 =
* Added: accessibility improvements — ARIA region for the SPA, skip-link to main content, `prefers-reduced-motion` support, RTL layout mirroring.

= 0.3.6 =
* Fixed: fatal error on the settings page with malformed `remote_repos` rows.
* Added: hardened SSRF protection for remote GitHub fetches (IPv6-aware resolution, per-record validation).
* Added: force-refresh clears the per-file remote content cache.

= 0.3.2 =
* Fixed: PHPCS compliance pass (96 errors / 38 warnings resolved).

= 0.3.1 =
* Fixed: admin rebuild panel 404 (wrong REST namespace).
* Changed: remote-repositories settings section now explains the tree-picker workflow.

= 0.3.0 =
* Changed: fresh installs default to remote-first sources (`remote` only); local filesystem sources moved under "Advanced — local filesystem (legacy)".
* Added: lookup-and-select tree picker for remote repositories with per-repo selection modes (`all`, `prefix`, `selected`).
* Added: admin REST endpoint `GET /remote/tree`.

= 0.2.0 =
* Chunked, async-by-default rebuild pipeline (`scan` → `pages` → `links` → `search` → `finalize`) driven by self-rescheduling WP-Cron ticks. Per-tick wall-clock + memory budgets prevent the historical "single 60 s+ PHP request crashes on a large repo" failure mode.
* Atomic staging-cache swap. A failed rebuild leaves the previous index intact instead of wiping the docs and leaving the SPA blank.
* Built-in vendor / dependency exclusion (`vendor/`, `node_modules/`, `bower_components/`, `.git/`, `.github/`, `dist/`, `build/`, `coverage/`, `tests/fixtures/`) applied during recursive scan to prune subdirectories before recursion. New `nvoos_docs_hub_force_include_globs` filter allow-lists specific vendored docs.
* Plugin-root `README.md` / `CHANGELOG.md` / `CONTRIBUTING.md` / `SECURITY.md` are now indexed unconditionally when the `root` source is enabled (no longer gated behind `WP_DEBUG`). `.context/*.md` remains gated behind `context_enabled` + `manage_options`.
* New source-priority (`root` > `base` > `addons` > `context` > `remote`) ensures the plugin-root README wins the canonical `readme` slug; addon READMEs receive suffixed slugs.
* New REST endpoints: `GET /rebuild/status`, `POST /rebuild/cancel`, `POST /rebuild/resume`. `POST /rebuild` returns HTTP 202 by default; pass `?sync=1` for the legacy inline behaviour.
* New WP-CLI command: `wp nvoos-docs rebuild [--async|--sync|--resume|--cancel]`.
* Admin UI: live progress panel polls `/rebuild/status` with start / resume / cancel buttons.
* New filters: `nvoos_docs_hub_force_include_globs`, `nvoos_docs_hub_pruned_dir_names`, `nvoos_docs_hub_source_priority`, `nvoos_docs_hub_rebuild_chunk_size`, `nvoos_docs_hub_rebuild_tick_budget`, `nvoos_docs_hub_max_files_total`. New action: `nvoos_docs_hub_rebuild_phase`.
* New setting: "Include per-addon README/CHANGELOG" (default on).
* Performance: `build_search_index()` now reuses cached page payloads instead of re-reading every file.

= 0.1.0 =
* Initial release.

== Upgrade Notice ==

= 0.17.0 =
Branding: the Docs Hub now shows a logo/wordmark from the NV oOS Design System brand kit (or Docs Hub settings), a branded footer, and an expanded Design System token bridge. No settings changes required — set the brand via Settings → NV oOS Docs Hub or the Design System brand kit.

= 0.16.0 =
Adds the nvoos_docs_hub_broken_link_out_of_scope filter for links to repository files outside the indexed docs tree. No settings changes required.

= 0.15.0 =
Lint accuracy improvements for plain-text files, derived descriptions and owner/length filters. No settings changes required.

= 0.14.0 =
The docs sidebar now displays pages in a nested, collapsible folder tree grouped by path, with the active page's folders expanded automatically. No settings changes required.

= 0.13.0 =
Adds optional GitHub PR authoring: propose edits to imported GitHub pages as pull requests from the Docs Editor. Off by default — enable it under Settings → NV oOS Docs Hub → GitHub PR Authoring and save a write-scoped token. Never auto-merges.

= 0.12.0 =
Adds an opt-in Docs Editor: edit Markdown and frontmatter in wp-admin with lint, preview, drafts, revisions, media uploads and an Edit link. Off by default — enable it under Settings → NV oOS Docs Hub → Docs Editor. Rebuild the index after updating.

= 0.11.0 =
Adds an optional AI documentation assistant with cited answers from your own docs. Off by default — enable it in Settings → NV oOS Docs Hub → AI Assistant and choose the NV oOS provider or your own API key.

= 0.10.0 =
Adds pretty page URLs with server-rendered content, SEO metadata, JSON-LD, canonical sitemap entries, 301 redirects, ETag/304 and Markdown negotiation. Route mode is off for existing sites until enabled; rebuild the index after updating.

= 0.9.0 =
Search 2.0: full-body, heading-aware search with phrases, prefix matching, bounded typo tolerance, synonyms, highlighted snippets, source/tag/type filters and a search results page with FlexSearch fallback. Rebuild the index after updating.

= 0.8.0 =
Adds opt-in analytics, page/section/code feedback, the Docs Hub Insights dashboard with CSV export, and content-health audit CLI commands. Analytics and feedback are off by default. Enable them under Settings → NV oOS Docs Hub → Analytics & Feedback.

= 0.7.0 =
Agent-ready release: llms.txt, llms-full.txt, Markdown export, skill.md, a read-only Docs MCP server with discovery documents, and a Connect AI header menu. All new endpoints are local and enabled by default; each has a setting to turn it off.

= 0.6.0 =
Metadata, visibility filtering, linting, a viewport-locked app shell and localized UI. The embedded docs browser now fills the viewport by default; use the new `layout="auto"` attribute or the Layout mode setting to keep the previous page-scrolling behaviour.

= 0.5.3 =
Reliability release — the docs index no longer goes blank while a rebuild runs after a settings save or plugin update. Recommended for all users.

= 0.5.2 =
Adds an optional "Get NV oOS Complete" upsell on the settings page. The plugin remains fully functional without a purchase — nothing is locked behind it.

= 0.5.1 =
The uploads content folder moved from `wp-content/uploads/docs/` to `wp-content/uploads/nvoos-docs-hub/content/`. Existing content is migrated automatically — no action needed.

= 0.5.0 =
New local-first default: Markdown dropped into `wp-content/uploads/docs/` is published with zero remote calls, and GitHub import is now opt-in. Existing installs using remote repositories keep them enabled automatically. Recommended for all users.

= 0.4.7 =
Compatibility release — fixes activation-time notices on WordPress 6.7+ and cleans up cron events on deactivation. Recommended for all users.

= 0.4.6 =
Packaging-only release — bundles the GPLv3 license file. No functional changes.

= 0.4.5 =
Security hardening release — uninstall and cache cleanup are symlink-safe. Recommended for all users.

= 0.4.4 =
Security hardening release — context-source content can no longer leak through search or the sitemap. Recommended for all users.

= 0.4.3 =
WordPress.org submission hardening — no functional changes for existing sites. Recommended for all users.

= 0.4.2 =
Local-page links and TOC anchors now navigate inside the SPA, and broken-link fix suggestions resolve relative to the source page. Recommended for all users.

= 0.4.1 =
Cache invalidation after plugin updates is fixed; the index no longer goes stale. Recommended for all users.

= 0.2.0 =
Asynchronous chunked rebuilds + vendor exclusion. The "Rebuild Documentation Index" button is now non-blocking; long rebuilds run across WP-Cron ticks. Default exclusions for `vendor/` and `node_modules/` mean third-party READMEs no longer pollute your docs.
