# Analytics, feedback & content health

NV oOS Docs Hub includes opt-in, privacy-first analytics, page/section/code
feedback, a Docs Hub Insights dashboard with CSV export, and content-health
auditing with a verification frontmatter writer.

**Everything is off by default.** Analytics and feedback are disabled until an
administrator enables them under **Settings → NV oOS Docs Hub → Analytics &
Feedback**. All data stays in your own WordPress database; no requests are sent
to NV Digital Solutions or any external service.

---

## Settings

| Setting | Default | Description |
|---------|---------|-------------|
| `analytics_enabled` | `false` | Collect page views, searches, clicks and agent reads |
| `analytics_retention_days` | `90` | Days to keep events and daily counters (1–365) |
| `feedback_enabled` | `false` | Show feedback widgets and accept `POST /feedback` |
| `feedback_types` | `["page"]` | Widgets: `page` (always on), optional `section` and `code` |
| `feedback_collect_email` | `false` | Show an optional email field on page feedback |

---

## What is collected

### Analytics events

Stored in `{prefix}nvoos_docs_events`:

| Column | Notes |
|--------|-------|
| `type` | `page_view`, `page_read`, `search`, `search_click`, `feedback`, `ai_answer`, `ai_feedback` |
| `source_class` | Coarse traffic class: `human`, `agent`, `crawler`, `unknown` |
| `slug`, `query`, `result_slug` | Page slug / search query (≤ 200 chars) / clicked result slug |
| `rating` | `1`, `-1` or `0` (feedback only) |
| `meta` | Allowlisted JSON only: `position`, `result_count`, `tokens`, `surface`, `kind`, `reason`, `model`, `refusal` |
| `created_at`, `day` | UTC timestamp and `Y-m-d` day |

Daily counters are upserted into `{prefix}nvoos_docs_daily`
(`day`, `metric`, `slug`, `value`) with metrics:
`page_view_human`, `page_view_agent`, `page_view_crawler`,
`page_view_unknown`, `view`, `search`, `search_click`, `zero_result`,
`feedback_up`, `feedback_down`, `ai_answer`, `ai_refusal`, `ai_feedback_up`,
`ai_feedback_down`.

**Never stored:** IP addresses, user-agent strings, cookies, referrers,
localStorage/sessionStorage identifiers, or any per-visitor identifier. Traffic
classification happens per request and only the resulting class is written.

### How traffic is classified

`NV_oOS_Docs_Hub_Events::classify( $accept, $user_agent )` plus the request URI:

1. `Accept` contains `text/markdown`, or the URI is a Markdown / `llms.txt` /
   `llms-full.txt` / `skill.md` / MCP path → `agent`.
2. User agent matches the crawler list (`GPTBot`, `OAI-SearchBot`, `ClaudeBot`,
   `PerplexityBot`, `Google-Extended`, `CCBot`, `Bingbot`, `Googlebot`, …) →
   `crawler`.
3. User agent matches the agent list (`ChatGPT-User`, `Claude-User`,
   `Claude-Code`, `curl`, `python-requests`, `node`, `undici`, `wget`,
   `HeadlessChrome`, `Playwright`, `Puppeteer`, `axios`, `Go-http-client`,
   `OkHttp`, `libwww-perl`, `PostmanRuntime`) → `agent`.
4. Browser-like user agent (`Mozilla/…`, `AppleWebKit`, `Gecko/`, `Safari/`,
   `Edg/`) → `human`.
5. Otherwise → `unknown`.

Both regex lists can be filtered with `nvoos_docs_hub_agent_user_agents`.

### DNT / GPC

If the request sends `Sec-GPC: 1` or `DNT: 1`, analytics events are not stored
(`POST /events` returns `204`). Explicit feedback submissions are still stored.
Respect for these headers can be disabled with the
`nvoos_docs_hub_respect_dnt` filter (default `true`).

### Feedback

Stored in `{prefix}nvoos_docs_feedback`: `slug`, `kind`
(`page`/`section`/`code`/`suggestion`/`agent`/`ai`), `rating`, `comment`
(≤ 2000 chars), `section_anchor`, `code_hash`, `source_class`, `page_url`,
`contact_email` (optional, only when enabled), `status`, `meta`, `dismissed_at`,
`created_at`, `day`.

Agent feedback submitted through the Docs MCP `submit_feedback` tool and AI
feedback use the same table.

---

## REST API

Base: `/wp-json/nvoos-docs/v1`

| Method | Path | Auth | Notes |
|--------|------|------|-------|
| POST | `/events` | Public | `{ "events": [ { "type": "page_view", "slug": "home" } ] }` — max 25 events, body ≤ 16 KB, 60/min per IP. `204` when analytics are off or DNT/GPC is set. Returns `{ accepted, skipped }`. |
| POST | `/feedback` | Public | `slug` required; `kind`, `rating` (`up`/`down`), `comment`, `section_anchor`, `code_hash`, `page_url`, `reason`, `email`. Honeypot `nvoos_docs_hp`. `403 feedback_disabled` when off; 20/min per IP. Returns `{ recorded: true, id }`. |
| GET | `/feedback` | Insights capability | Filters `since`, `until`, `kind`, `rating`, `slug`, `source_class`, `dismissed` (`open`/`dismissed`), `page`, `per_page` (≤ 100). Returns `{ items, total, pages }`. |
| POST | `/feedback/dismiss` | Insights capability + nonce | `{ id }` → `{ dismissed: true, id }`. Clears the analytics cache. |
| GET | `/insights/export` | Insights capability + nonce | `dataset=events\|feedback\|searches`, optional `from`/`to`. Streams `text/csv` with formula-injection escaping. |

"Nonce" means `X-WP-Nonce` header or `_wpnonce` query/body parameter created
with `wp_create_nonce( 'wp_rest' )`.

### Example: submit events

```bash
curl -X POST https://example.com/wp-json/nvoos-docs/v1/events \
  -H 'Content-Type: application/json' \
  -d '{"events":[{"type":"page_view","slug":"getting-started"},{"type":"search","query":"webhooks"}]}'
```

### Example: submit feedback

```bash
curl -X POST https://example.com/wp-json/nvoos-docs/v1/feedback \
  -H 'Content-Type: application/json' \
  -d '{"slug":"getting-started","kind":"page","rating":"up","comment":"Clear walkthrough"}'
```

---

## Feedback widgets

The docs SPA renders feedback only when `feedback_enabled` is true:

- **Page widget** (always available): "Was this page helpful?" with 👍/👎
  buttons, an optional comment form and, when `feedback_collect_email` is on,
  an optional email field. A vote is remembered per page in `sessionStorage`.
- **Section widget** (when `section` is in `feedback_types`): a compact prompt
  after each `##` heading, posting immediately with `section_anchor`.
- **Code widget** (when `code` is in `feedback_types`): a compact prompt under
  each fenced code block, posting immediately with `code_hash`.

All controls are keyboard operable with `aria-pressed`, `aria-label` and live
`role="status"` / `role="alert"` regions. Every label is localized via the
server-built string map (`nvoos_docs_hub_ui_strings`).

---

## Insights dashboard

**Settings → Docs Hub Insights** (submenu of Settings; slug
`nvoos-docs-hub-insights`). Capability defaults to `manage_options` and is
filterable via `nvoos_docs_hub_insights_capability`.

- **Traffic** — total views, pages viewed, human/agent/crawler split, top
  pages with CSS bars, export events CSV.
- **Search** — searches, clicks, CTR, zero-result count, top queries,
  zero-result queries, top clicked results, export searches CSV.
- **Feedback** — totals (up/down/open), feedback list with dismiss form,
  export feedback CSV.
- **Content health** — expired verification, stale pages, unowned pages,
  broken links and lint counts from the audit snapshot (works even when
  analytics are off).

Date controls: 7 / 30 / 90-day presets plus custom `from`/`to` dates. Summary
data is cached in a 5-minute transient (`nvoos_docs_hub_analytics_cache_ttl`);
dismissals and pruning clear the cache.

---

## Content health & verification

The audit snapshot (`nvoos_docs_hub_audit_summary` option) is refreshed at the
end of every rebuild and daily by `nvoos_docs_hub_audit_cron`:

- **Expired** — `verification.status` (or `stored_status`) is `expired`.
- **Stale** — `last_modified` older than the per-page `review_interval_days`
  or the global **Review interval** setting (default 90 days).
- **Unowned** — no `owner` / verification owner.
- **Broken links** and **lint** counts from the manifest.

When expired pages exist, a dismissible notice is shown only on the Docs Hub
Settings and Insights screens.

### Verification frontmatter writer

`wp nvoos-docs verify <slug>` writes the `verification` block in the page's
YAML frontmatter:

```yaml
verification:
  status: verified
  expiresAt: "2027-03-18"
  verifiedAt: "2026-12-18T10:00:00+00:00"
  verifiedBy: 7
  owner: docs-team
```

- Only the `uploads` source is editable by default (filter
  `nvoos_docs_hub_verify_sources`); remote sources return a read-only error.
- Writes are atomic (temp file + rename), reject symlinks and paths escaping
  the base directory, preserve the rest of the frontmatter, and cap files at
  5 MB.
- `--no-verify` resets to `status: not_verified` and removes the expiry.
- `--status=outdated` marks the page outdated without extending expiry.

---

## WP-CLI

```bash
# Refresh and print the content-health audit
wp nvoos-docs audit
wp nvoos-docs audit --format=json
wp nvoos-docs audit --strict          # exit non-zero when issues exist

# Update verification frontmatter
wp nvoos-docs verify getting-started --days=90 --status=verified
wp nvoos-docs verify getting-started --no-verify

# Privacy-first traffic/search/feedback summary
wp nvoos-docs stats --days=30 --format=json
```

---

## Retention & pruning

Events and daily counters older than `analytics_retention_days` are deleted by
the daily `nvoos_docs_hub_prune_events` task (also filterable via
`nvoos_docs_hub_analytics_retention_days`, clamped 1–365). Feedback is kept
until an administrator deletes it or the plugin is uninstalled.

Deactivating the plugin unschedules both `nvoos_docs_hub_audit_cron` and
`nvoos_docs_hub_prune_events`. Uninstalling removes all three tables, the
`schema version`, `audit summary` options, analytics transients and the
scheduled hooks.

---

## WordPress privacy tools

`NV_oOS_Docs_Hub_Privacy` registers:

- **Suggested privacy policy content** under **Settings → Privacy → Policy
  Guide** (data practices, retention, no identifiers).
- **Personal-data exporter** (`nvoos-docs-hub`): exports feedback rows whose
  stored `contact_email` matches, 200 per page, group "Docs Hub feedback".
- **Personal-data eraser** (`nvoos-docs-hub`): clears `comment`,
  `contact_email` and `meta` on matching rows while keeping the anonymised row
  for aggregate counts; explains that analytics contain no personal identifiers.

---

## Hooks

### Filters

| Filter | Default | Purpose |
|--------|---------|---------|
| `nvoos_docs_hub_analytics_retention_days` | `90` | Retention window (1–365) |
| `nvoos_docs_hub_agent_user_agents` | built-in regex lists | Traffic classification patterns |
| `nvoos_docs_hub_respect_dnt` | `true` | Honour `Sec-GPC` / `DNT` |
| `nvoos_docs_hub_analytics_cache_ttl` | `300` | Insights summary cache TTL |
| `nvoos_docs_hub_analytics_summary` | computed array | Filter the summary before caching |
| `nvoos_docs_hub_insights_capability` | `manage_options` | Capability for Insights + feedback admin endpoints |
| `nvoos_docs_hub_feedback_kinds` | page, suggestion + enabled section/code | Allowed public feedback kinds |
| `nvoos_docs_hub_feedback_origin_check` | `true` | Reject cross-origin feedback when an `Origin` header is sent |
| `nvoos_docs_hub_verify_sources` | `['uploads']` | Editable sources for `verify` |
| `nvoos_docs_hub_verify_base_dir` | uploads docs dir | Base directory for the verification writer |

### Actions

| Action | Arguments |
|--------|-----------|
| `nvoos_docs_hub_schema_installed` | `$version` |
| `nvoos_docs_hub_event_recorded` | `$id, $type, $args` |
| `nvoos_docs_hub_feedback_recorded` | `$id, $args` |
| `nvoos_docs_hub_page_verified` | `$slug, $result` |
