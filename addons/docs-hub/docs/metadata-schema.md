# Docs Hub frontmatter metadata schema

Docs Hub reads an optional YAML-subset frontmatter block at the very top of each
Markdown file and turns it into manifest, page and search metadata. Every field
is optional; documents without frontmatter keep working exactly as before.

```yaml
---
title: Configuring Webhooks
description: Create, verify and rotate inbound webhook endpoints.
sidebarTitle: Webhooks
icon: 🔗
tags: [webhooks, integration]
keywords:
  - webhook secret
  - signature
type: how-to
status: published
audience: [logged-in, editor]
owner: integrations-team
review_interval_days: 120
verification:
  status: verified
  expiresAt: 2027-06-30
  owner: integrations-team
aliases: [guides/webhooks]
related: [reference/webhook-events]
canonical: https://example.com/docs/webhooks
boost: 1.5
metadata:
  difficulty: intermediate
---
```

## Supported YAML subset

The parser is dependency-free and never evaluates PHP, so a few YAML features are
intentionally unsupported:

- `key: value` scalars, single- or double-quoted strings (quotes may contain
  colons and inline `#` characters), booleans, `null`, integers and floats.
- Inline flow lists (`[a, b]`) and indented block lists (`- item`).
- Indented nested maps up to depth 3 (used by `verification`, `metadata` and
  `structuredData`).
- `#` comment lines and trailing comments preceded by whitespace.
- UTF-8 BOM and CRLF or LF line endings.

Unsupported syntax is reported as a parse error (see **Lint** below) and the
remaining fields are still parsed. Limits: 32 KB per frontmatter block, 100
keys, 100 items per list, 8 KB per string, nesting depth 3. Oversized or
malformed input never fatals — the page is indexed with the fields that parsed.

## Fields

| Field | Type | Default | Purpose |
|-------|------|---------|---------|
| `title` | string | first H1 / filename | Page title shown in navigation, search and the document title. |
| `description` | string | derived from content | Short summary rendered under the page H1, included in search results and used by `llms.txt` surfaces. |
| `slug` | string | derived from path | Override the page slug. |
| `order` | integer | — | Sort position inside the page's group. |
| `sidebarTitle` | string | `title` | Shorter label for the sidebar (`sidebar_title` is accepted as an alias). |
| `icon` | string | — | Emoji or short text icon rendered before the sidebar label (decorative, hidden from screen readers). |
| `tags` | list of strings | `[]` | Free-form tags — searchable; useful for grouping and filtering. |
| `keywords` | list of strings | `[]` | Extra search terms that are not visible on the page. |
| `type` | enum | — | Diátaxis content type: `tutorial`, `how-to`, `reference` or `explanation`. Invalid values are ignored and flagged by the linter. |
| `status` | enum | `published` | `published`, `draft` or `deprecated`. Unknown values are treated conservatively as `draft`. Draft pages are hidden from navigation, search and the sitemap for everyone except editors (who can still read them directly). Deprecated pages stay directly readable but are treated as non-public by the sitemap and external indexing surfaces. |
| `hidden` | boolean | `false` | Hide the page from navigation, search and the sitemap; it stays reachable by direct slug for signed-in readers who can access it. |
| `noindex` | boolean | `false` | Exclude the page from the sitemap and external indexing surfaces while keeping it in navigation/search. |
| `searchable` | boolean | `true` | Set to `false` to keep a public page out of the internal search index. |
| `boost` | number | `1.0` | Search ranking multiplier, accepted range `0.1`–`10`. Out-of-range values fall back to `1.0`. |
| `audience` | list of strings | `[]` | Restrict direct access to specific user groups. See **Audience groups** below. |
| `owner` | string | — | Team or person responsible for the page; shown in the verification tooltip and flagged by the linter when missing. |
| `review_interval_days` | integer | site setting (90) | Days after which the page is considered stale by the linter. Range `1`–`3650`. |
| `verification` | map | — | Content verification block. See **Verification** below. |
| `aliases` | list of strings | `[]` | Alternate slugs. `redirect_from` is accepted as a legacy alias and merged with `aliases`. |
| `related` | list of slugs | `[]` | Related pages (used by discovery/link surfaces). |
| `canonical` | string | — | Canonical URL override for external indexing. |
| `metadata` | map | `{}` | Free-form custom metadata (nested maps up to depth 3). |
| `structuredData` | map | `{}` | Extra structured data for external indexing surfaces. |
| `toc` | boolean | `true` | Set to `false` to hide the "On this page" table of contents for the page. |

## Verification

```yaml
verification:
  status: verified        # verified | outdated | expired | not_verified
  expiresAt: 2027-06-30   # expires_at is accepted as an alias
  owner: integrations-team
```

- When `status` is omitted or unrecognised it defaults to `not_verified`.
- `expiresAt` accepts an ISO date (`YYYY-MM-DD`) or timestamp. A date-only
  value is treated as the **end of that day in UTC**.
- If the expiry date has passed, the effective status becomes `expired`
  regardless of the stored status.
- The page header renders a badge with the effective status, the owner and the
  expiry date. The linter reports `verification_expired` for expired pages and
  `missing_owner` when the top-level `owner` field is not set.

## Audience groups

`audience` restricts who can read the page. Leave it empty (default) and access
follows the site-wide **Allow Public (Guest) Access** setting.

Recognised group identifiers:

| Group | Matches |
|-------|---------|
| `logged-in` | Any signed-in user (this includes administrators). |
| `admin` | Users with the `manage_options` capability. |
| role slugs (e.g. `editor`, `author`, `subscriber`) | Users with that WordPress role. |

Administrators can always read every page. Group matching is case-insensitive
and de-duplicated; at most 50 groups are kept. The `nvoos_docs_hub_user_groups`
filter can add custom groups.

Visibility is enforced on the REST API, the sitemap and caches:

- `/manifest`, `/pages/{slug}` and `/search` strip pages the current user may
  not read (guests receive `404` for a restricted page; signed-in users without
  the required group receive `403`).
- Cache variants are keyed by a visibility signature (`public`, `auth`, or a
  group hash). Public responses remain cacheable; authenticated responses send
  `Cache-Control: private, no-store`.
- Pages with `status: draft` (including unknown statuses) and `.context` source
  files are never exposed to non-editors. The editor capability defaults to
  `manage_options` and is filterable with `nvoos_docs_hub_editor_capability`.

## Lint

The linter validates metadata and document structure. Run it from the command
line, the admin REST API, or read the summary card on the settings page:

```bash
wp nvoos-docs lint                # Human-readable report
wp nvoos-docs lint --format=json  # Machine-readable report
wp nvoos-docs lint --strict       # Exit non-zero when warnings are present
```

`GET /wp-json/nvoos-docs/v1/lint` (administrators only) returns the same report
as JSON. The manifest includes `lint_summary` (`errors`, `warnings`, `by_code`)
for the settings card.

Markdown structure rules (`missing_title`, `multiple_h1`, `heading_hierarchy_skip`,
`unlabeled_code_fence`, `image_missing_alt`, `broken_anchor`, image asset checks
and frontmatter parse errors) apply to Markdown pages only. `.txt` files are
treated as plain text — ASCII diagrams, narration scripts and config files are
not parsed for Markdown headings, fences, images or anchors.

| Code | Level | Trigger |
|------|-------|---------|
| `frontmatter_parse_error` | error | The frontmatter block contains unsupported or malformed syntax (Markdown pages only). |
| `missing_title` | error | No `title` and no usable H1 (Markdown pages only). |
| `invalid_type` | error | `type` is present but not one of the four content types. |
| `invalid_status` | error | `status` is present but not `published`, `draft` or `deprecated`. |
| `missing_description` | warning | No `description` in frontmatter and no opening paragraph to derive an excerpt from (the manifest description counts). |
| `invalid_boost` | warning | `boost` is not numeric or outside `0.1`–`10`. |
| `duplicate_title` | warning | Another page shares the same title. |
| `multiple_h1` | warning | More than one level-1 heading (Markdown pages only). |
| `heading_hierarchy_skip` | warning | A heading jumps more than one level, e.g. H1 → H3 (Markdown pages only). |
| `unlabeled_code_fence` | warning | A fenced code block has no language identifier (Markdown pages only). |
| `image_missing_alt` | warning | Markdown image without alt text (Markdown pages only). |
| `broken_anchor` | warning | In-page link targets a heading that does not exist; inline code spans are ignored (Markdown pages only). |
| `verification_expired` | warning | `verification.expiresAt` is in the past. |
| `missing_owner` | warning | The top-level `owner` field is not set and `nvoos_docs_hub_default_owner` returns no fallback. |
| `stale_page` | warning | The file has not been modified within `review_interval_days` (or the site's configured review interval). |
| `page_too_long` | warning | The page exceeds 5,000 words (filterable with `nvoos_docs_hub_lint_max_words`; `0` disables the check). |

## Backward compatibility

Existing frontmatter keys (`title`, `description`, `order`, `slug`, `sidebar_title`,
`redirect_from`, …) keep their previous meaning. Schema 2 only adds fields —
manifest consumers that ignore unknown keys continue to work. Site owners who
prefer the previous page-scrolling layout can set `layout="auto"` on the
shortcode/block or choose **Layout mode → Auto** in the settings.
