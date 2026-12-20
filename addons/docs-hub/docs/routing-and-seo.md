# Routing, pretty URLs & SEO

Since v0.10.0 the Docs Hub can serve each public documentation page as a real,
indexable URL with server-rendered content, metadata, structured data,
redirects and conditional caching — while keeping the shortcode, block, hash
router and island modes unchanged.

## Enabling route mode

**Settings → NV oOS Docs Hub → Routing & SEO → Pretty URLs (Route Mode)**

- Fresh installs: **on** by default.
- Upgrades: **off** by default (nothing changes until you opt in).

Route mode requires pretty permalinks. With plain permalinks the same pages
are reachable via query parameters:

```
/?nvoos_docs_route=page&nvoos_docs_slug={slug}
/?nvoos_docs_route=search
```

The URL base is the existing **Docs URL Base** setting (`route_base`, default
`docs`). If the base collides with an existing WordPress page or a reserved
prefix (`wp-json`, `wp-admin`, `wp-content`, `wp-includes`, `feed`, `mcp`),
route rules are skipped and the page routes return 404 until you choose a
different base.

## URLs

| Purpose | URL |
|---------|-----|
| Page (HTML) | `/{base}/{slug}` (redirect resolution, visibility checked) |
| Page (Markdown) | `/{base}/{slug}.md` |
| Search shell | `/{base}/search` (`noindex`) |
| LLM directory | `/llms.txt`, `/{base}/llms.txt` |
| Full text | `/llms-full.txt`, `/{base}/llms-full.txt` |
| Capability summary | `/skill.md` |
| MCP | `POST /mcp` + `/.well-known/mcp*` |

Pages served in route mode are self-contained HTML5 documents:

- server-rendered `<article class="dh-prerender">` content (headings with
  github-slugger-compatible ids, lists, GFM tables, code fences, blockquotes,
  inline formatting, task lists, links/images, `:::note|tip|warning|danger`
  callouts) so crawlers and no-JS visitors see the full page;
- the Docs Hub stylesheet and SPA bundle, with the pre-rendered config in the
  mount's `data-config` attribute; the SPA hydrates over the pre-render in
  `BrowserRouter` mode (basename = route base path);
- SEO head tags and, for indexable pages, a JSON-LD `@graph`.

Raw HTML in Markdown is escaped (never passed through) and the rendered HTML
is always filtered through an explicit `wp_kses()` allowlist.

### Link resolution

Relative Markdown links resolve against the page's directory and then the
indexed slug map, in both render modes:

- `*.md` links become `/{base}/{slug}` (route mode) or `#/{slug}` (hash mode)
  when the target page is indexed; heading anchors are preserved.
- **Directory links** (no extension, e.g. `getting-started/`,
  `user-guides/chat/`) resolve to the directory's landing page in priority
  order: `<dir>/README.md` → `<dir>/index.md` → the directory slug itself.
  When no landing page is indexed the link is left untouched. Anchors are
  preserved (`features/chat/#setup` → `/{base}/features/chat/readme#setup`).
- Image and other relative assets resolve through `{asset_base_url}` when it
  is configured; absolute URLs are protocol-checked and passed through.

## SEO metadata

For each page the head contains:

- `<title>{title} — {site title}</title>` (separator filterable with
  `nvoos_docs_hub_seo_title_separator`);
- `<meta name="description">` from frontmatter `description` or a ≤ 155-char
  content excerpt;
- `<link rel="canonical">` (frontmatter `canonical` overrides the route URL);
- `<meta name="robots">`: `noindex, follow` for frontmatter `noindex: true`,
  `hidden: true`, non-published status, `.context` sources or audience-restricted
  pages; otherwise `index, follow, max-image-preview:large`;
- Open Graph (`og:type`, `og:title`, `og:description`, `og:url`, `og:site_name`,
  `og:image`) and Twitter card tags (image from frontmatter `og_image`/`image`
  or the **Default Social Image URL** setting);
- `<meta name="keywords">` from frontmatter `keywords` + `tags`;
- `<link rel="prev">` / `<link rel="next">` when the page has neighbours;
- `<link rel="icon">` when a site icon is set.

`noindex` only affects external indexing (robots, JSON-LD, sitemap). Markdown
exports, `llms.txt`, MCP and search keep working unchanged (use
`searchable: false` to exclude a page from search).

### JSON-LD `@graph`

Indexable pages include a `schema.org` `@graph` with:

- `Organization` (`{home}#organization`, name from **Organization Name** or the
  site title, logo from **Organization Logo URL** or the site icon);
- `WebSite` (`{home}#website`);
- `WebPage` (`{page-url}#webpage`);
- `BreadcrumbList` (`{page-url}#breadcrumb`, Home → existing ancestor slugs →
  current page);
- `TechArticle` (`{page-url}#article`, `headline`, `description`,
  `dateModified` from the file mtime, `datePublished` from frontmatter `date`,
  author from frontmatter `author`/`owner`, publisher reference, `image`,
  `inLanguage`).

Frontmatter `structuredData` entities (an object or list of objects with a
non-empty `@type`) are appended to the graph; entries without `@type` are
dropped. Noindex pages omit the graph entirely. JSON is encoded with
`JSON_HEX_TAG` so `</script>` sequences cannot break out of the script tag.

## Sitemap

When route mode is enabled the WordPress sitemap provider (`nvoos-docs`)
emits canonical `/{base}/{slug}` URLs with `lastmod`, excluding hidden,
noindex, draft, context and audience-restricted pages. It never emits `#/`
fragments.

When route mode is disabled the provider returns no documentation entries
(pages have no crawlable URL in hash mode). The provider registration stays
harmless; the existing `nvoos_docs_hub_sitemap_enabled` filter still works.

## Redirects

Two sources are combined into a redirect map:

1. **Frontmatter aliases** — `aliases: [old-name, /legacy/page.md]` (the legacy
   `redirect_from` key is merged into `aliases`). Values are normalised: lower
   case, leading/trailing slashes stripped, `.md` suffix and `docs/` or route
   base prefixes removed. Existing page slugs always win over aliases.
2. **Rename history** — during every rebuild (sync or chunked) the previous
   live manifest is compared with the new one by source + relative path; when a
   page's slug changed, the old slug is recorded in `slug-history.json` (last
   200 entries).

Old page URLs and old `.md` URLs return `301` with the `Location` header set to
the current page URL (query string preserved). Resolution follows at most two
hops, refuses loops, never redirects to a slug missing from the current
manifest, and applies the same visibility check as the target page (unknown or
unauthorized targets return 404 rather than leaking existence).

List the active map with:

```sh
wp nvoos-docs redirects
wp nvoos-docs redirects --format=json
```

## Caching, headers & content negotiation

Public page responses send:

- `Content-Type: text/html; charset=utf-8`
- `X-Content-Type-Options: nosniff`
- `Cache-Control: public, max-age=300`
- weak `ETag` (`W/"{cache_version}-page-{slug}"`) with `If-None-Match` → `304`
- `Vary: Accept`
- `Link: <{md-url}>; rel="alternate"; type="text/markdown", <{llms-url}>; rel="describedby"`

Restricted/authenticated reads send `Cache-Control: private, no-store` and do
not share cache entries with the public variant.

### `Accept: text/markdown`

An explicit `text/markdown` preference (for example `Accept: text/markdown` or
`text/markdown, text/html;q=0.9`) on a page URL returns the Markdown export
with `Content-Type: text/markdown; charset=utf-8`, `Vary: Accept` and the
existing Markdown ETag/304 handling. `*/*` and normal browser Accept headers
receive HTML. Markdown reads are recorded as agent reads when analytics is on.

## Search route

`/{base}/search` serves a `noindex, follow` HTML shell titled
“Search — {site}” that boots the SPA search page (with a `<noscript>` GET form
fallback). It has no JSON-LD, no canonical link, is excluded from the sitemap,
and supports ETag/304.

## Settings

**Settings → NV oOS Docs Hub → Routing & SEO**

| Setting | Default | Description |
|---------|---------|-------------|
| `route_mode_enabled` | on (fresh) / off (upgrades) | Serve pages at `/{base}/{slug}` with SSR + SEO + sitemap + redirects |
| `og_image_default` | empty | Absolute http(s) URL of the default social image (1200×630 recommended) |
| `org_name` | empty | Organization name for JSON-LD (defaults to the site title) |
| `org_logo_url` | empty | Organization logo URL for JSON-LD (defaults to the site icon) |

The OG image generator is intentionally not included in 0.10.0 — a static
default image (`og_image_default`) plus per-page `og_image` frontmatter covers
the common case without bundling fonts or image libraries.

## Filters

| Filter | Purpose |
|--------|---------|
| `nvoos_docs_hub_route_base` | Route base slug |
| `nvoos_docs_hub_reserved_route_bases` | Reserved base names |
| `nvoos_docs_hub_route_document` | Full HTML document (html, config, head, body) |
| `nvoos_docs_hub_seo_title` | Page title before the site title |
| `nvoos_docs_hub_seo_title_separator` | Title separator (default ` — `) |
| `nvoos_docs_hub_seo_description` | Meta description |
| `nvoos_docs_hub_seo_canonical` | Canonical URL |
| `nvoos_docs_hub_seo_robots` | Robots directives |
| `nvoos_docs_hub_seo_head` | Full head markup |
| `nvoos_docs_hub_json_ld` | JSON-LD graph array |
| `nvoos_docs_hub_rendered_html_max_bytes` | Max stored `content_html` per page (default 1 MB) |

## Rebuilds

Rebuilds (sync and chunked) render each page's HTML when route mode is on and
store `content_html` with `content_html_mode` / `content_html_base` in the page
payload. Pages larger than the stored-HTML cap are flagged `content_html_skipped`
and rendered on the fly by the router. If stored HTML is missing or was built
for a different mode/base, the router renders it on demand instead.

After enabling route mode, trigger a rebuild (WP-CLI `wp nvoos-docs sync` or
the settings button) so the rewrite rules flush and pre-rendered HTML is
stored.
