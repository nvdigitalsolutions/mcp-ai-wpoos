# Search 2.0 Reference

NV oOS Docs Hub 0.9.0 upgrades search from a flat substring scan to a
full-body, heading-aware, field-weighted engine with a dedicated results page.
This document covers the index, query syntax, ranking, REST/MCP contracts,
settings and filters.

## How it works

1. **Rebuild** — every sync or chunked rebuild builds a schema v2 search bundle
   (`search-bundle.json` plus the legacy `search-index.json` rows) from the
   indexed page payloads, then promotes it atomically with the manifest.
2. **Query** — `GET /wp-json/nvoos-docs/v1/search` (or the MCP `search` tool)
   calls `NV_oOS_Docs_Hub_Search::search()`, which filters the docs for the
   current visitor, scores them and returns snippets + highlight offsets.
3. **UI** — the header search box (WAI-ARIA combobox) shows the top 10 matches
   and a “See all N results” footer that opens the full results page at
   `#/search?q=…` (or the in-memory `/search` route inside the Pro SPA island).

If the REST endpoint fails, the search box falls back to the client-side
FlexSearch index built from the manifest (same result shape: `snippet`,
`anchor`, `description`, `excerpt`).

## Index v2

Built by `NV_oOS_Docs_Hub_Search_Indexer`:

- **Chunks** are split at `##` and `###` headings and carry the heading's
  github-slugger-compatible anchor (duplicate headings get `-1`, `-2`
  suffixes; `#` resets the anchor to `''`). Fenced code blocks stay atomic
  (never split mid-fence, capped at 1,200 chars) and keep their code tokens.
- **Plain text only** — inline Markdown is stripped while inline-code content
  is preserved; no HTML is stored.
- **Limits** — 600 characters per chunk (filter
  `nvoos_docs_hub_search_chunk_max_chars`), chunks shorter than 80 characters
  merge into a same-anchor neighbour, and at most 200 chunks per page (filter
  `nvoos_docs_hub_search_chunks_per_page`).
- **Exclusions** — `hidden: true` and `searchable: false` pages are not
  indexed. Drafts, audience-gated pages and `.context` files stay in the index
  and are filtered per visitor at query time by `NV_oOS_Docs_Hub_Visibility`.
- **Statistics** — `doc_freq` (unique documents per token) and `total_docs`
  power IDF; `schema: 2` and `cache_version` identify the bundle.
- **Size budget** — 8 MB serialized (filter
  `nvoos_docs_hub_search_index_max_bytes`). When exceeded, the indexer trims
  in deterministic low-priority order (lowest boost → title → slug): trailing
  chunks first, then remaining chunks, then whole documents. The bundle gets
  `truncated: true`, the `nvoos_docs_hub_search_index_truncated` action fires,
  and a `search_index_truncated` warning is recorded in the manifest lint
  summary (return `false` from `nvoos_docs_hub_lint_search_truncation_warning`
  to acknowledge an expected truncation and omit the warning).
- **Legacy fallback** — a stale or v1 index (plain rows without chunks) keeps
  working: the engine treats the row's `excerpt` as its body text.

## Query syntax

| Syntax | Behaviour |
|--------|-----------|
| `deploy` | Exact token match (lowest-case normalized) |
| `depl` | Prefix match when the term is 2+ characters (`depl` → `deploy`, `deployment`) |
| `"deploy the plugin"` | Quoted phrase — contiguous substring match on lowercased, whitespace-collapsed field text |
| `depoly` | Bounded typo tolerance for terms of 4+ characters (Damerau–Levenshtein edit distance 1–2; transpositions count as one edit). Can be disabled with the `search_fuzzy_enabled` setting or the `nvoos_docs_hub_search_fuzzy` filter |
| `wp-json`, `class_name`, `v1.2` | Punctuation `-`, `_` and `.` stay inside the token; compound tokens also emit their sub-parts |
| stopwords | ~65 English stopwords (the, and, of, how, …) are ignored; a stopword-only query returns no results. Filter `nvoos_docs_hub_search_stopwords` |

### Synonyms

Add rules under **Settings → NV oOS Docs Hub → Search → Synonyms**, one per
line:

```
deploy => release, publish
config => configuration, settings
```

Synonyms expand a query term at **0.7×** weight. Programmatically they can be
added with the `nvoos_docs_hub_search_synonyms` filter (`term => string[]`).

## Ranking

For each query term and field, matches contribute:

```
(1 + log(tf)) × IDF × match_factor × field_weight × boost
IDF = log(1 + total_docs / (1 + doc_freq))
```

- **Field weights** (filter `nvoos_docs_hub_search_weights`):
  `title` 10, `keywords` 6, `description` 5, `headings` 4, `body` 1.
- **Match factors**: exact 1.0, synonym 0.7, prefix 0.75, fuzzy 0.6 (distance
  1) / 0.4 (distance 2).
- **Boost**: the frontmatter `boost` value clamped to 0.1–10 (default 1).
- **Phrases**: matched contiguous occurrences contribute with the same field
  weights and boost.

Results are grouped by match type before scoring:

| Group | Rank | `match_type` |
|-------|------|--------------|
| Title | 4 | `title` |
| Heading or quoted phrase | 3 | `heading` / `phrase` |
| Body, description, keywords | 2 | `body` |

Within a group, higher scores rank first; ties break by title (case-insensitive)
then slug, so output is deterministic. A boost reorders results within a group
but never lets a body match outrank a title match.

### Frontmatter tuning

```yaml
---
title: Deploying the Plugin
description: How to deploy to production.
keywords: [release, publish]
tags: [ops]
boost: 2.5
searchable: true   # set false to exclude from search entirely
---
```

## REST contract

`GET /wp-json/nvoos-docs/v1/search`

| Parameter | Type | Default | Notes |
|-----------|------|---------|-------|
| `q` | string | required | Trimmed to 100 characters. Empty → 400 `missing_query`. |
| `limit` | integer | `search_max_results` setting (20) | Clamped 1–50 |
| `offset` | integer | 0 | Pagination offset |
| `source` | string | `''` | Filter by doc source (`base`, `uploads`, …), max 64 chars |
| `tag` | string | `''` | Filter by tag (case-insensitive), max 64 chars |
| `type` | string | `''` | One of `tutorial`, `how-to`, `reference`, `explanation`; anything else → 400 `invalid_type` |

Response:

```json
{
  "results": [
    {
      "slug": "deploy-guide",
      "title": "Deploying the Plugin",
      "description": "How to deploy to production.",
      "snippet": "Run the deploy command to publish. The deployment pipeline …",
      "highlights": [ { "start": 8, "end": 14 } ],
      "anchor": "run",
      "score": 14.52,
      "match_type": "title",
      "url": "https://example.com/docs/deploy-guide",
      "md_url": "https://example.com/docs/deploy-guide.md",
      "source": "base",
      "plugin_name": "Core",
      "type": "how-to",
      "excerpt": "Run the deploy command to publish. The deployment pipeline …"
    }
  ],
  "total": 12,
  "query": "deploy",
  "limit": 10,
  "offset": 0
}
```

- `excerpt` is kept as a legacy alias of `snippet`.
- `highlights` are character offsets into `snippet` (render them as text +
  `<mark>` segments, never as raw HTML).
- `total` is the full match count before slicing.
- When no index exists yet the response is
  `{ results: [], total: 0, query, limit, offset, fallback: true }`.
- Public responses carry `Cache-Control: public, max-age=300` and a weak
  `ETag` derived from the manifest `cache_version`, query parameters and
  visibility signature; send `If-None-Match` to get `304 Not Modified`.
  Non-public responses get `Cache-Control: private, no-store` and no ETag.

### MCP tool

The Docs MCP server's `search` tool delegates to the same engine with
`query`, `limit` (1–20), `offset`, `source` and `tag`, and returns
`structuredContent: { results, total, query, offset? }`. Search events are
logged with surface `mcp` when analytics are enabled.

### Retrieval helper (RAG)

`NV_oOS_Docs_Hub_Search::search_chunks( $query, $limit = 10, $threshold = 0.0, $args = array() )`
returns per-chunk rows for retrieval-augmented generation:

```php
array(
  'slug'   => 'deploy-guide',
  'title'  => 'Deploying the Plugin',
  'anchor' => 'run',
  'text'   => 'Run the deploy command to publish. …',
  'url'    => 'https://example.com/docs/deploy-guide',
  'score'  => 16.42,
)
```

## Results page

- Route: `#/search?q=deploy` under the default hash router, or `/search` when
  the app is mounted with `router: 'memory'` (Pro SPA island).
- URL parameters: `q`, `source`, `tag`, `type`, `page` (1-based; 10 results per
  page).
- Filters are populated from the manifest's sources, types and tags; changing
  one resets the page to 1. “Clear filters” removes the filter params.
- Empty, loading and error states are rendered with a retry button; the
  document title updates to `Search results for “q” — Docs`.
- Snippets are rendered as React text nodes with `<mark>` wrappers.

## Settings

**Settings → NV oOS Docs Hub → Search**

| Setting | Default | Description |
|---------|---------|-------------|
| Maximum results (`search_max_results`) | 20 | Default `limit` for the results page/REST API (1–50) |
| Typo tolerance (`search_fuzzy_enabled`) | on | Bounded fuzzy matching for 4+ character terms |
| Search results page (`search_page_enabled`) | on | Show “See all results” and the `/search` route |
| Synonyms (`search_synonyms`) | empty | `term => a, b` rules, max 200 lines |

## Filters & action

| Hook | Purpose |
|------|---------|
| `nvoos_docs_hub_search_weights` | Field weight map |
| `nvoos_docs_hub_search_stopwords` | Stopword list |
| `nvoos_docs_hub_search_synonyms` | Synonym map (`term => string[]`) |
| `nvoos_docs_hub_search_fuzzy` | Enable/disable typo tolerance |
| `nvoos_docs_hub_search_index_max_bytes` | Bundle size budget (default 8,388,608) |
| `nvoos_docs_hub_lint_search_truncation_warning` | Whether a trimmed bundle records the `search_index_truncated` lint warning (default `true`) |
| `nvoos_docs_hub_search_chunks_per_page` | Chunk cap per page (default 200) |
| `nvoos_docs_hub_search_chunk_max_chars` | Chunk length cap (default 600) |
| `nvoos_docs_hub_search_index_truncated` (action) | Fired when the bundle is trimmed to fit its budget |

## Privacy & visibility

- Search honors the same visibility rules as the rest of the hub: `.context`
  documents are admin-only, drafts require an editor, audience-gated pages
  require a matching group, and `hidden` / `searchable: false` entries are
  never indexed.
- Search queries are only logged when **analytics** is enabled (see
  `docs/analytics-privacy.md`); no IP addresses or user agents are stored.
