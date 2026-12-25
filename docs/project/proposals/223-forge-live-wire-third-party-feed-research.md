# Proposal 223 — Research: a live third-party feed on a managed forge site

> Companion to `223-forge-live-wire-third-party-feed-proposal.md`.
> Verified 2026-12-22. Sources are linked inline; the NUGL numbers are
> measurements, not estimates.

---

## 0. Why this research exists

The forge's model is build-time content: `wp/v2` + `wc/v3` through
content-layer loaders, embedded in a static `dist/`. Proposal 135 added a
managed tier (Node runtime, `/api/*` endpoint routes, revalidate). Neither
covers a **live third-party feed** — data that is not WordPress, not in the
content layer, and wrong within minutes of a build.

NUGL is the driver. This file records the source contract, the standards that
decide the shape, and the NUGL measurements that make it concrete.

---

## 1. The NUGL measurement (2026-12-22)

### 1.1 The feed

`GET https://nugl.ai/api/news` → `200 application/json`, 34,883 bytes,
112 items.

`GET https://nugl.com/api/v1/wire` → `200 application/json`, 54,819 bytes,
112 items. It is a proxy with operational metadata:

```json
{
  "mode": "live",
  "retrieved_at": "2026-12-22T03:16:38.024788+00:00",
  "last_good_at": "2026-12-22T03:16:38.024788+00:00",
  "partial": false,
  "failed_topics": [],
  "topics_available": ["market", "cannabis", "crypto", "ai", "psychedelics"],
  "cached": true,
  "message": null,
  "source": "https://nugl.ai/api/news",
  "ttl_seconds": 300,
  "items": [
    {
      "id": "7c7aadcc-fddf-4c62-bcfc-c9f2b34fc8f2",
      "source_type": "external_wire",
      "title": "The US Congress passes the Death Bets Act, …",
      "category": "ai",
      "publisher_name": "Techmeme",
      "publisher_url": "https://www.techmeme.com/261221/p49#a261221p49",
      "image_url": null,
      "published_at": "2026-12-22T03:10:02Z"
    }
  ]
}
```

**Category distribution (112 items):** `cannabis` 24, `crypto` 23,
`psychedelics` 23, `ai` 22, `market` 20.
**Publishers:** MarketWatch 20, Marijuana Moment 20, Psychedelic Alpha 19,
Cointelegraph 13, Techmeme 10, Decrypt 6, The Block 4, Psymposia 4,
Bullying Sin Fronteras 2, TechCrunch 2.
**`source_type`:** `external_wire` for 112/112.
**`image_url`:** frequently `null`; when present it points at a publisher CDN
(`images.mktw.net/im-77770215`, …).

### 1.2 Where it renders on nugl.com

| Surface | Wire in the HTML? | Detail |
|---|---|---|
| `/news` | **No** — `0` wire items in the prerender | title/description/OG carry "Powered by NUGL.ai"; the list is fetched client-side from `/api/v1/wire` |
| `/` (home) | **Yes** | `fresh_cover.mode: "wire"` + a `slides[]` of `wire_item`, inside `__NUGL_PRELOAD__` |
| `/api/v1/search` | Yes | `{ articles: {...}, wire: {...} }` |

The home-page wire is a **featured pick** (one `fresh_cover` + a slide set),
not the list. `/news` is the list.

### 1.3 The WordPress corpus (the rest of the site)

`staging.nugl.com` — `staging.nugl.com/wp-json/` is a real WordPress:

- `name: NUGL`, `description: For the People By the People`,
  `url: https://staging.nugl.com`, `timezone: America/Los_Angeles`.
- Namespaces include `wp/v2`, `jet-engine/v1`, `jet-form-builder/v1`,
  `jet-smart-filters-api/v1`, `elementor/v1`, `elementor-pro/v1`,
  `nvoos-forge/v1`, `mcp`, `wp-abilities/v1`, `objectcache/v1`.
- `wp/v2/posts` — **537**; `wp/v2/pages` — **36**.
- The home page is `home-v2` (id 23187), `template: elementor_header_footer`,
  **313** `elementor` refs, **0** `wp-block` — pure Elementor.
- Gate probe `GET /wp-json/nvoos-forge/v1/gate` →
  `{"maintenance":false,"mode":"off","plugin":null}` — the gate is open.
- **But** the HTML front is the **Under Construction Page** plugin: `/` and
  `/home-v2/` both answer the same 3,379-byte holding page ("NUGL is under
  construction"). So `analyze --design` would read the holding page until
  that plugin is off.

### 1.4 What the public `nugl.com` is

A CRA React build (`/static/js/main.0149d487.js`, 495 KB) with its own
`/api/v1/*` backend, SSR head + body (`__NUGL_PRELOAD__`, `article-body >
article-content`). Routes in the bundle: `/`, `/latest`, `/news`, `/shop`,
`/advertise`, `/terms`, `/privacy-policy`, `/cookie-policy`, `/sound`,
`/search`, `/section/:section`, `/story/:slug`, `/in-store/:slug`,
`/tools/edible-dosage-calculator`, `/unsubscribe`, `/links`, `/admin/*`.
The article feed is `/api/v1/articles` → `{ items, total, page, page_size,
has_more }`, 537 total, 12 per page, with `id: "wp:nugl.com:22810"` and a
`source_id` — the corpus was exported from WordPress.

**Consequence for the proposal:** the forge *source* is `staging.nugl.com`
(the WP corpus); the *design language* is the new `nugl.com` React front end
(Proposal 098), not the old Elementor theme. The two are different things.

---

## 2. Standards and industry practice

### 2.1 Build-time vs runtime is a content-class decision

Astro's data-fetching guidance: *"In static generation mode, remote API calls
execute on the build server, baking the resolved data into static HTML"*;
*"If SSR mode is enabled, any fetch calls will be executed at runtime."*
(https://docs.astro.build/en/guides/data-fetching/,
https://sallehmohdali.com/blog/astro-data-fetching/)

The content-collections guidance is explicit that a *custom loader* is the
build-time path: *"To fetch remote data at build time, you can build a custom
loader to retrieve your data and update the data store."*
(https://docs.astro.build/en/guides/content-collections/)

A "news list" is the documented runtime example: *"For dynamic content that
doesn't change often (like news lists), use caching or ISR to reduce server
load."* (https://eastondev.com/blog/en/posts/dev/20251202-astro-ssr-guide/)

Astro's roadmap discussion on route caching names the goal directly:
*"Support TTL, stale-while-revalidate (SWR), and ETag-based caching. Cache in
the CDN where possible, using HTTP cache or CacheStorage."*
(https://github.com/withastro/roadmap/discussions/1131)

**Adopted:** the wire is a *runtime* read — an SSR route + an `/api`
endpoint — never a content-layer collection (§5.2/§5.3 of the proposal).

### 2.2 HTTP caching is the mechanism

RFC 5861 defines the two extensions the design relies on:

- *"The stale-while-revalidate extension provides origin servers with a
  mechanism for dictating that stale content should be served from a cache."*
- `stale-if-error` keeps serving the cached copy when the origin fails.
  (https://datatracker.ietf.org/doc/html/rfc5861)

The CDN guidance is to put the policy on the response:
*`Cache-Control: public, max-age=300, stale-while-revalidate=3600,
stale-if-error=86400`*. (https://blog.blazingcdn.com/en-us/cache-control-stale-while-revalidate-cdn-caching,
https://webperfclinic.com/article/stale-while-revalidate-cache-control-2026)

Two caveats that matter for the template's header emission:

- `stale-while-revalidate` is a **no-op without a cache to serve from**
  (https://www.cache-control.com/cache-validation-and-conditional-requests/serving-stale-content-with-stale-while-revalidate/).
- It must not be combined with `must-revalidate` / `proxy-revalidate` /
  `no-store` — the directives contradict each other.

**Adopted:** the generated route emits a `Cache-Control` with all three
directives, and the in-process TTL cache is the "cache to serve from".

### 2.3 A third-party origin belongs behind a server-side proxy

The headless-CMS caching literature is consistent:

- *"stale-while-revalidate and stale-if-error remove waiting and absorb CMS
  outages without any application change."*
  (https://headless-cms-integration.com/data-fetching-caching-strategies/)
- *"stale-while-revalidate=3600 lets the CDN serve the stale version for up to
  an hour while it revalidates in the background — zero waiting."*
  (https://unfoldcms.com/blog/headless-cms-rate-limiting-caching)
- *"Cache purge requests can remove specific cache data across the CDN … and
  stale-while-revalidate can give a sense of freshness while still providing
  speed."*
  (https://www.timekeeponline.com/blog/optimizing-content-caching-strategies-for-api-based-cms-architectures)
- *"The stale-while-revalidate pattern serves cached content immediately
  while asynchronously fetching fresh content in the background."*
  (https://www.contentstack.com/academy/courses/apis-and-developer-tooling/performance-caching-and-frontend-integration)

**Adopted:** the page never fetches `nugl.ai`; the BFF route is the single
allowed outbound fetch, and it owns the allowlist, the timeout, the cap, the
projection and the fallback.

### 2.4 CSP, CORS and images

- A third-party `Access-Control-Allow-Origin: *` is observed on `nugl.ai`
  today, but it is **not a contract** — an external publisher can change it.
  The proxy makes CORS irrelevant to the browser.
- The template's CSP is `connect-src 'self'` (+ declared vendors, 130). The
  proxy keeps it that way; only a wire **image host** list needs an explicit
  `img-src` entry.
- Wire images are third-party content: do not localise at build time (139
  localises the *site's* media); render a text-only card when the host is not
  allow-listed.

### 2.5 The forge's own precedents (what "reuse" means)

| Precedent | Reused as |
|---|---|
| 096 — content-layer loaders | the *non*-model: the wire is deliberately not a collection |
| 135 — managed tier + endpoint routes | the `/api/<name>` route shape, the fail-closed `runtime` assert, `routeRules` |
| 130 — tracker/CSP allowlist | the `img-src` host-allowlist discipline |
| 139 — media localization | the snapshot-as-zero-state idea (never a collection) |
| 152 — gated sources | the allowlist/no-spoofing rule for an external fetch target |
| 165 — publication gate | the route is public and must not be gated |
| 172 — composition gates | `verify --feeds` is a new gate of the same shape |
| 182/216 — site MCP | `feed_get` is a read-only MCP tool, the same surface pattern |

---

## 2.6 Prior art observed (emergentai / shed, 2026-12-22)

Not a source for any code — a pattern reference. Inspected because the public
`nugl.com` page loads `https://assets.emergent.sh/scripts/emergent-main.js`
and the user pointed at the `emergentai` GitHub org.

**Org reality check.** `github.com/emergentai` is a Toronto AI lab with 10
public repos (`shed`, `autogtm`, `factlock`, `sims`, `claude-code-rich-ui`,
`demo`, `pothole-detection-poc`, `yolov12-onnxruntime-web`, `.github`,
`emergentai.github.io`) — **none is the NUGL backend**, and
`github.com/nugl` has no public repos. `emergent.sh` is the build platform the
page was previewed on; `emergent-main.js` is its preview logger, not the
site's backend. The backend remains a private service (Cloudflare-fronted,
`x-ratelimit-limit: 90` on `/api/v1/wire`).

**`shed` — one Node process, per-app isolation.** Its README states the
invariant before the features: *"One Node process. Each app has its own
subdomain and its own SQLite file, so apps can't read each other. Nothing you
upload runs on the server."* That validates the managed tier's topology
(per-site Node entry, not a shared process) and the boundary rule the feed
route follows: a **fixed allowlisted fetch**, never a user-supplied URL.

**`emergent-main.js` — a live example of the runtime-script class.** Four
practices map onto the feed design:

| Observed | Applies to the feed route as |
|---|---|
| `postMessage` payloads capped (`MAX_BODY_CHARS = 500`, `MAX_OUTER_HTML_CHARS = 1000`), wrapped in `try/catch` — *"Logging must NEVER break the host app"* | The envelope is a **projection** (allowlisted fields, `maxItems`), never the raw upstream body; a feed failure never breaks the page |
| `retryTracker` — a 30 s sliding window counting consecutive failures per `METHOD url`, reset on success | The route's server-side failure bookkeeping / stale counter |
| `online`/`offline` events — the client distinguishes network from HTTP | The island distinguishes "upstream stale" from "route unreachable" |
| `outcome` taxonomy: `success \| http_error \| network_error \| abort \| timeout` | The envelope's `mode` (`live \| cached \| fallback`) should carry the same granularity |

**Conclusion:** the observations confirm the proposal — the proxy is the
boundary, the payload is a projection, the failure taxonomy matters, and the
per-site process isolation is the right tier shape. No change to §5.

---

## 3. Design rationale — what was considered and rejected

| Alternative | Why not |
|---|---|
| **Wire as a `wp/v2` collection** | It is not WordPress; there is no CPT behind it; a rebuild per 300 s is 288 rebuilds/day for a sidebar |
| **Wire as a content-layer loader** | Build-time data, stale within the hour, and a third-party outage becomes a build failure |
| **Client-side fetch from the page** | CORS not a contract; CSP `connect-src` would have to open; no server cache; invisible to crawlers/JS-off; the `/news` prerender is *already* an empty shell |
| **A static snapshot only** | Correct at the moment of build and wrong 5 minutes later — the "silently stale" failure the forge's "never silently truncate" rule forbids |
| **A separate "wire service"** | Duplicates the managed runtime's BFF, its cache and its deployment; the forge already has a Node process on that tier |
| **Localise wire images** | Couples the build to a third-party CDN; the images are not site content (139 is for site media) |

---

## 4. Open questions (mirrored from the proposal §9)

1. Per-feed vs per-topic fragment TTL — the upstream fan-out is per topic.
2. Whether the upstream's operational metadata is first-class in the forged
   envelope or opaque.
3. Where the snapshot file lives (`src/content/…` vs `nvoos.json`).
4. Search over the wire — deferred.
5. NUGL's corpus decision (WP body vs `/api/v1` field set) — a prerequisite
   for the NUGL run, not for the feed mechanism.
