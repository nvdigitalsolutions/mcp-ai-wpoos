# Agent-ready documentation endpoints

NV oOS Docs Hub publishes your documentation for AI assistants and agents
using plain files, Markdown, and a built-in read-only Model Context Protocol
(MCP) server. Every endpoint is generated locally by your WordPress site —
no data is sent to an external service.

## Endpoints

Pretty URLs are available when permalinks are enabled. With plain
permalinks (or when the route base collides with a page), the REST
fallbacks under `/wp-json/nvoos-docs/v1/` always work.

| Purpose | Pretty URL | REST fallback |
|---------|------------|---------------|
| Page (HTML, route mode) | `/docs/{slug}` | `/?nvoos_docs_route=page&nvoos_docs_slug={slug}` (plain permalinks) |
| Search page shell (noindex) | `/docs/search` | `/?nvoos_docs_route=search` |
| LLM directory | `/llms.txt` and `/docs/llms.txt` | `/wp-json/nvoos-docs/v1/llms.txt` |
| Full concatenated docs | `/llms-full.txt` and `/docs/llms-full.txt` | `/wp-json/nvoos-docs/v1/llms-full.txt` |
| Page Markdown | `/docs/{slug}.md` | `/wp-json/nvoos-docs/v1/pages/{slug}.md` or `/markdown/{slug}` |
| Capability summary | `/skill.md` | `/wp-json/nvoos-docs/v1/skill.md` |
| MCP server (JSON-RPC 2.0) | `POST /mcp` | `POST /wp-json/nvoos-docs/v1/mcp` |
| MCP discovery | `/.well-known/mcp`, `/.well-known/mcp.json` | `/wp-json/nvoos-docs/v1/discovery/mcp` |
| Server card | `/.well-known/mcp/server-card.json` | `/wp-json/nvoos-docs/v1/discovery/server-card.json` |
| Server cards list | `/.well-known/mcp/server-cards.json` | `/wp-json/nvoos-docs/v1/discovery/server-cards.json` |

The route base defaults to `docs` and can be changed in
**Settings → NV oOS Docs Hub → Route base** (or the
`nvoos_docs_hub_route_base` filter). If the base collides with an existing
page or a reserved WordPress path, the base routes are skipped and the REST
fallbacks remain available.

### Response details

- **Page URLs (route mode, v0.10.0).** When **Pretty URLs (Route Mode)** is
  enabled, `/{base}/{slug}` serves a self-contained HTML document with
  server-rendered content, SEO metadata, schema.org JSON-LD and `Link`
  headers (`Link: <{md-url}>; rel="alternate"; type="text/markdown",
  <{llms-url}>; rel="describedby"`). Send `Accept: text/markdown` to the page
  URL to receive the Markdown export instead of HTML (recorded as an agent
  read). Weak `ETag` + `If-None-Match` returns `304`; public pages are
  `Cache-Control: public, max-age=300`, restricted reads are `private,
  no-store`. Old slugs (frontmatter `aliases` / `redirect_from` or recorded
  renames) return `301` to the current page URL or `.md` URL.
- `llms.txt` / `llms-full.txt` / `skill.md` / `.md` pages use
  `Content-Type: text/markdown; charset=utf-8`, `X-Content-Type-Options:
  nosniff`, an `ETag`, and `If-None-Match` → `304 Not Modified`.
- Markdown page responses also send
  `Link: <md-url>; rel="alternate"; type="text/markdown", <llms-url>; rel="describedby"`.
- `llms-full.txt` returns `413` when the generated output exceeds the
  configured size cap (default 2 MB; change with the `llms_full_max_bytes`
  setting or `nvoos_docs_hub_llms_full_max_bytes` filter).
- Send `?frontmatter=1` on a page Markdown request to include the raw YAML
  frontmatter block; it is stripped by default.
- Visibility controls apply everywhere: hidden pages, `noindex` pages,
  drafts, audience-restricted pages and `.context` files are excluded for
  guests. Authenticated editors/admins receive their visible variant with
  `Cache-Control: private, no-store`; the public variant is cacheable.

## MCP server

The Docs MCP server is stateless JSON-RPC 2.0 over HTTP
(`POST /mcp`). Supported methods:

- `initialize` — negotiates the protocol version (supports `2025-06-18`,
  `2025-03-26`, `2024-11-05`) and returns server info.
- `notifications/initialized` — accepted with `202 Accepted` and no body.
- `ping` — returns an empty result object.
- `tools/list` — returns the tool schemas and annotations.
- `tools/call` — invokes one of the tools below.

### Tools

| Tool | Arguments | Behaviour |
|------|-----------|-----------|
| `search` | `query` (1–200 chars), `limit` (1–20, default 10), `source?`, `tag?` | Searches the visibility-filtered index. |
| `read_page` | `slug` or `path`, `section?` (heading anchor), `max_chars` (100–100000, default 20000) | Returns Markdown with frontmatter stripped plus structured metadata (`truncated` flags truncation). |
| `list_pages` | `prefix?`, `source?` | Lists visible pages (capped at 500) with URLs and verification status. |
| `submit_feedback` | `slug` or `path`, `message` (10–2000 chars), `kind?` | Records agent feedback in the local feedback table. |

Errors follow JSON-RPC semantics: invalid JSON `-32700`, invalid request
`-32600`, unknown method `-32601`, unknown tool or invalid params `-32602`.
Tool execution failures (for example a missing page) return a normal
result with `isError: true`.

### Connect an MCP client

1. Find the MCP endpoint URL under **Settings → NV oOS Docs Hub** or open
   the **Connect AI** menu in the docs header and choose **Copy MCP server
   URL** (or **Copy install command**). The button is hidden when all
   agent-ready surfaces are disabled.
2. For Claude Code:

   ```bash
   claude mcp add --transport http nvoos-docs https://example.com/mcp
   ```

   Users with plain permalinks should pass
   `https://example.com/?rest_route=/nvoos-docs/v1/mcp` (the URL shown by
   the copy button already resolves correctly).
3. For any other MCP-compatible client, add an HTTP (Streamable HTTP / JSON)
   transport server pointing at the same URL. Discovery documents under
   `/.well-known/mcp*` describe the server and its tools.

### Rate limits

Requests are rate-limited with transient counters keyed by a salted hash of
the client IP (raw IP addresses are never stored) plus a per-site counter:

| Bucket | Per IP / minute | Per site / minute |
|--------|-----------------|-------------------|
| MCP (`mcp`) | 60 | 600 |
| Feedback (`feedback`) | 10 | 300 |
| Routes (`routes`) | 120 | 2000 |

Over-limit responses return HTTP `429` with a `Retry-After` header. Adjust
limits with the `nvoos_docs_hub_rate_limits` filter and the client IP with
`nvoos_docs_hub_rate_limit_ip`.

## Settings

| Setting | Default | Effect |
|---------|---------|--------|
| `site_title` | site name + " Docs" | H1 of `llms.txt` and skill name. |
| `site_description` | site tagline | Summary line in `llms.txt` and server cards. |
| `route_base` | `docs` | Base path for `/{base}/{slug}.md` and `/{base}/llms.txt`. |
| `llms_txt_enabled` | on | Serves `llms.txt` (off → 404). |
| `llms_full_enabled` | on | Serves `llms-full.txt` (off → 404). |
| `llms_full_max_bytes` | 2097152 | Size cap for `llms-full.txt` (1 KB–10 MB). |
| `skill_md_enabled` | on | Serves `skill.md` (off → 404). |
| `mcp_enabled` | on | Serves the MCP server and discovery documents (off → 404). |

## Customisation

- **Explicit `skill.md`**: place a `skill.md` (≤ 64 KB, non-symlink) in the
  uploads docs folder, or point `nvoos_docs_hub_skill_file` at a file to
  override the generated capability summary.
- **MCP URL**: filter `nvoos_docs_hub_mcp_url`.
- **Titles/descriptions**: filters `nvoos_docs_hub_site_title` and
  `nvoos_docs_hub_site_description`.
- **Reserved route bases**: filter `nvoos_docs_hub_reserved_route_bases`.
- **Frontmatter fields** advertised in metadata: see
  [`metadata-schema.md`](metadata-schema.md).

## Privacy

All agent-ready endpoints are served by your WordPress installation. They
do not call any third-party service, and feedback is stored in your local
`{prefix}nvoos_docs_feedback` database table (removed on uninstall). No raw
IP addresses or user agents are stored by the rate limiter.
