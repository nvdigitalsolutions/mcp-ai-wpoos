# Cache and prewarm a managed forge site

Extracted from the deploy skill, 2026-12-07.

## Static HTML

- The deploy static handler is the only place that can set headers on
  prerendered `.html`; Astro middleware never sees those requests.
- Public HTML: `public, s-maxage=300, stale-while-revalidate=600`.
- Private paths: `cart`, `checkout`, `account`, `search`, `preview`, `api`,
  `wp-`, `mcp`, `manage`; `no-store`, as are `404.html` and `500.html`.
- The publication gate's `no-store` must win; the static handler must not
  overwrite an existing `cache-control`.
- `/_astro/*` stays content-hashed and immutable; `manage-assets/*` stays
  `no-cache`.

## Boot warm

- `server.js` reads `dist/client/sitemap.xml`, takes up to
  `NVOOS_PREWARM_LIMIT` (default 50) URLs, and fetches them with
  `NVOOS_PREWARM_CONCURRENCY` (default 3).
- Fetch the URL's **own origin** from the sitemap, not `127.0.0.1`. A local
  warm can use a different cache key when the proxy's public host is not
  pinned at runtime. `NVOOS_PREWARM_ORIGIN` overrides the base for local tests.
- `NVOOS_PREWARM=0` disables; `NVOOS_PREWARM_INTERVAL` (seconds) adds a
  periodic re-warm. With Astro `memoryCache` SWR, a boot warm is usually
  enough.
- Verify `[prewarm] warmed N/M public URLs` and `X-Astro-Cache: HIT` on a
  product URL never opened before.

## Edge cache

- Origin `s-maxage` is not an edge cache. Cloudflare serves HTML as `DYNAMIC`
  and bypasses a dynamic media proxy; add a Cache Rule or media Page Rule.
- Writing Cache Rules/Page Rules requires the connection to grant
  `cache-settings.write` / `page-rules.write` (or `zone.write`). A read-only
  MCP connection returns 403 even though GETs work.
- Verify with `cf-cache-status: HIT` and an `age` header. Use
  `X-Astro-Cache` to tell an origin hit from an edge hit, and never judge a
  cache change from a `?cb=` request — that is a new key by design.
