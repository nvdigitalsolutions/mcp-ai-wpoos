# Proposal 223 — Forge live wire: a runtime third-party feed on a managed site

> Status: **draft** (2026-12-22). Proposal only — no implementation.
> Extends Proposal 096 (Astro Forge), 135 (managed tier + domain topology),
> 139 (media localization), 152 (gated-source auth), 165 (publication gate),
> 172 (brand composition) and 182/216 (the forged-site MCP surface).
> Companion: `223-forge-live-wire-third-party-feed-research.md` and
> `223-forge-live-wire-third-party-feed-implementation-plan.md`.
> Driver: `nugl.com` — a site whose article corpus is WordPress (`staging.nugl.com`)
> but whose **news wire is a live third-party feed** (`nugl.ai/api/news`).
>
> **Conversion note (2026-12-22).** A managed forge site already runs against
> the NUGL source at
> `https://nodejs-1695560-6832307.cloudwaysnodeapps.com` (`/api/health` →
> `runtime: managed`; `x-nvoos-gate: coming-soon`; `/api/feed/wire` → 404). The
> NUGL work is therefore a **conversion** of that deployed staging forge into
> the new-design build — see the implementation plan **§8b (Phase 7)**.

---

## 1. Executive summary

The forge's model is *content-layer loaders*: every collection is fetched at
**build time**, embedded in the static output, and refreshed by a rebuild. That
model is correct for posts and pages and it is what makes a forged site cheap to
serve — no runtime read path, no failure mode, a deterministic artifact.

It does not cover a site that carries **live third-party data**. NUGL is the
first: its WordPress corpus is forgeable exactly like every other site in the
fleet, but its `/news` surface and its home-page "fresh cover" are a **news
wire** — 112 items from 10 external publishers, refreshed on a **300 s TTL**,
served by `https://nugl.ai/api/news` and proxied by `nugl.com/api/v1/wire`.
That content is not in WordPress, cannot be in WordPress, and must not be baked
into a build: a static snapshot of a 5-minute feed is wrong 5 minutes after the
build.

Proposal answer, in one line:

> **A `feeds` profile block: a named, allowlisted, server-side-cached runtime
> read path on the managed tier — a generated `/api/<feed>` route (the BFF
> proxy, the same shape as the existing endpoint routes), rendered into the
> page by an SSR route or a small island, with RFC 5861 cache semantics and a
> fail-soft stale fallback. The build never depends on it.**

The wire is the *first* instance, not a special case. The block is general:
any `{ url, ttl }` third-party JSON endpoint — a news wire, a stock ticker, an
events calendar — is expressible. The forge already has every piece except the
emission: managed tier (135), endpoint routes, the publication gate (165), the
MCP surface (182/216), and the profile/verify pipeline (096).

---

## 2. Problem statement

### 2.1 What the forge models, and what it cannot

| Data class | Source | Freshness | Forge today |
|---|---|---|---|
| Posts / pages | `wp/v2` | webhook → rebuild | ✅ content-layer loader |
| Products | `wc/v3` | webhook → rebuild | ✅ storefront preset |
| Media | WP uploads | build-time | ✅ localised (139) |
| **Live wire** | **third-party JSON** | **300 s TTL** | ❌ **no read path** |

The forge's managed tier (135) added a Node runtime, `/api/*` endpoint routes,
tag-based revalidate and the `/manage` surface — but every route it generates is
a **proxy to WordPress** or a **revalidate hook**. None of them is "fetch a
third-party URL, cache it, render it". That is the gap.

### 2.2 Why the wire cannot be a collection

Three properties rule out the content-layer loader:

1. **Freshness.** A build is minutes-to-hours old; the wire's TTL is 300 s. A
   baked wire is a stale wire on every page load after the first.
2. **Volume and cost.** 112 items × 5 topics, refreshed ~288 times a day. A
   rebuild per refresh would rebuild the whole site 288 times a day for a
   sidebar.
3. **Failure domain.** The wire is an **external** dependency. A build that
   reads it turns a third-party outage into a *deploy failure* — the forge's
   "never silently truncate" rule, inverted into "never silently fail the
   build".

A live read path is the right shape: it can be cached at the edge, it can fail
soft (serve the last good copy), and it never blocks a deploy.

### 2.3 Why it cannot be plain client-side fetch either

The obvious alternative — a `<script>` in the page fetching
`nugl.ai/api/news` directly — fails four ways:

- **CORS.** The feed's `Access-Control-Allow-Origin: *` is present today but is
  not a contract; an external publisher can change it and break the page.
- **CSP.** The template's `connect-src` is `'self'` (plus a declared vendor
  list, 130). A third-party origin has to be explicitly allow-listed.
- **No server cache.** Every visitor pays an origin round-trip and a cold
  cache; no `stale-while-revalidate`, no `ETag`.
- **SEO / no-JS.** The wire is invisible to crawlers and to a JS-off visitor —
  which matters because `/news` is a *public* surface whose description is
  "fresh headlines across markets, cannabis, digital assets, AI and
  psychedelics".

The managed tier's `/api` route + SSR render is the correct middle: one
server-side fetch, cached, rendered into the HTML, with a client-side refresh
as an enhancement.

---

## 3. Findings — the source contract (verified 2026-12-22)

### 3.1 The feed

`GET https://nugl.ai/api/news` → `200 application/json`, ~34 KB, 112 items.

```
id, title, content, category, publisher_name, publisher_url, image_url, published_at
```

The NUGL backend proxies it at `GET https://nugl.com/api/v1/wire` and adds
operational metadata:

| Field | Observed value | Meaning |
|---|---|---|
| `source` | `https://nugl.ai/api/news` | upstream URL (operator-visible) |
| `mode` | `live` | `live` / `cached` / `fallback` |
| `retrieved_at` | ISO-8601 | when the fan-out ran |
| `last_good_at` | ISO-8601 | last successful fan-out |
| `partial` | `false` | some topics failed |
| `failed_topics` | `[]` | per-topic failures |
| `topics_available` | `market, cannabis, crypto, ai, psychedelics` | fan-out topics |
| `cached` | `true` | served from the 300 s cache |
| `ttl_seconds` | `300` | cache lifetime |
| `items[]` | 112 | `id, source_type, title, category, publisher_name, publisher_url, image_url, published_at` |

`source_type` is `external_wire` for all 112. `image_url` is frequently
`null`; a wire item with an image usually points at a publisher CDN
(`images.mktw.net`, `cdn.cointelegraph.com`, …) which is a **third-party image
host** — see §5.5.

### 3.2 Where it renders

| Surface | Today | Notes |
|---|---|---|
| `/news` | full wire; **empty HTML shell** (`0` wire items in the prerender — client-fetched from `/api/v1/wire`) | the SEO/description travel; the *data* does not |
| `/` (home) | `fresh_cover.mode: "wire"` + a `slides[]` of `wire_item` **baked into `__NUGL_PRELOAD__`** | the wire *is* in the initial HTML here |
| `/api/v1/search` | `{ articles, wire }` — search spans both | search must not silently exclude the wire |

The home-page wire is a *featured pick* (one cover + a slide set), not the full
list; `/news` is the list.

### 3.3 The WordPress corpus (the rest of the site)

`staging.nugl.com` — 537 posts, 36 pages, Elementor (`elementor_header_footer`),
JetEngine / JetFormBuilder / JetSmartFilters, and **`nvoos-forge/v1` is
already installed** (the forge bridge). Gate probe:
`{"maintenance":false,"mode":"off"}` — but the HTML front is wrapped by the
**Under Construction Page** plugin (`/` and `/home-v2/` both answer the
3,379-byte holding page), so `analyze --design` would read the holding page
until that plugin is off.

> **Note.** The forge *source* is `staging.nugl.com`, not `nugl.com`. The
> public `nugl.com` is a CRA React app (its own `/api/v1/` backend) — see §6.4.
> The design language for the rebuild comes from the new React front end
> (Proposal 098), not from the old Elementor theme.

---

## 4. Industry standards (research summary)

Full sources and quotes in the companion research file. The five that shape the
design:

1. **Build-time vs runtime is a content-class decision.** Astro's own data
   fetching guidance: in static mode remote calls execute on the build server
   and bake into the HTML; with SSR enabled the same `fetch` runs at request
   time. A "news list" is the canonical runtime example — caching or ISR is
   the recommended treatment for "dynamic content that doesn't change often".
2. **HTTP caching is the mechanism, not an application cache.** RFC 5861
   (`stale-while-revalidate`, `stale-if-error`) is the standard way to serve a
   stale copy while the origin revalidates, and to absorb an origin outage
   without an application change. The industry guidance is to put the TTL on
   the response (`Cache-Control: public, max-age=300,
   stale-while-revalidate=3600, stale-if-error=86400`) and let the CDN do the
   work.
3. **`stale-while-revalidate` is a no-op without a cache to serve from**, and
   is meaningless on a response with `must-revalidate`/`proxy-revalidate` or
   `no-store` — the directives must not be combined.
4. **A third-party origin belongs behind a server-side proxy** when the page
   needs it for SEO, when CORS/CSP would be fragile, or when a cache is
   wanted. The proxy is the boundary that owns the allowlist, the timeout,
   the cache and the fallback.
5. **Preview/draft stays cookie-scoped and token-exchanged** (135 §3.2); a
   published wire is public and must never be gated.

---

## 5. Design

### 5.1 The profile block

```ts
/** Proposal 223 — a live third-party JSON feed read at request time. */
export interface ForgeFeed {
	/** Route slug: the generated route is `/api/<name>` (and the render seam). */
	name: string;
	/** Absolute HTTPS URL — the only fetch target the runtime may make. */
	url: string;
	/** Cache lifetime in seconds. Default 300. */
	ttl?: number;
	/**
	 * Field projection — the allow-list of item keys copied into the
	 * response. Absent = the whole item (bounded by the runtime's size cap).
	 */
	fields?: string[];
	/**
	 * Response shape. `opaque` (default) passes the upstream array through
	 * unchanged under `items`. `envelope` expects the upstream's own
	 * `{ items, total, ... }` and re-emits a normalised envelope.
	 */
	shape?: 'opaque' | 'envelope';
	/** Hard cap on items emitted (defense against a runaway feed). */
	maxItems?: number;
	/**
	 * Extra hosts the item images may live on (a publisher CDN), for the
	 * template's remote-image rules and the CSP `img-src`.
	 */
	imageHosts?: string[];
	/** Topics to keep (the upstream's category field). Absent = all. */
	topics?: string[];
}
```

Mounted on `SiteProfile` as `feeds?: ForgeFeed[]` — optional, so every existing
`sites/*.json` is byte-compatible (the 135 §2.1 pattern).

The NUGL instance:

```json
"feeds": [
	{
		"name": "wire",
		"url": "https://nugl.ai/api/news",
		"ttl": 300,
		"maxItems": 120,
		"shape": "envelope",
		"fields": ["id", "title", "category", "publisher_name", "publisher_url", "image_url", "published_at"],
		"imageHosts": ["images.mktw.net", "cdn.cointelegraph.com", "images.coindesk.com"],
		"topics": ["cannabis", "crypto", "ai", "market", "psychedelics"]
	}
]
```

> **The wire is the first instance, not the only one.** Any third-party JSON
> feed with a TTL fits. A `shape: envelope` feed that also carries its own
> operational metadata (`mode`, `retrieved_at`, `last_good_at`, `partial`,
> `failed_topics`) — as `/api/v1/wire` does — is emitted as a normalised
> envelope so the template can show "live / stale" without knowing the
> upstream.

### 5.2 The generated route — `/api/<name>`

A standard Astro **endpoint** in the managed template
(`src/pages/api/[feed].ts` or one file per declared feed), generated by the
scaffold only when `feeds` is non-empty and `deploy.runtime: "managed"` — a
static site has no runtime and **must fail closed** if a feed is declared
(same rule as `deploy.runtime` and `commerce.onSite`: `scaffold` throws).

Behaviour, in order:

1. **Allowlist.** The URL is the profile's `url` only — never a query
   parameter, never a header. A feed's `url` must be `https:` and not a
   private/literal range (the forge's `lib/ssrf.ts` guard is reused).
2. **Cache.** An in-process TTL cache (the 300 s `ttl`) keyed by feed name,
   plus `Cache-Control: public, max-age=<ttl>, stale-while-revalidate=<4×ttl>,
   stale-if-error=<24h>`. On a hit: serve; on a miss: fetch with a **hard
   timeout** (5 s) and a **size cap** (1 MB).
3. **Projection.** Copy only the declared `fields`; cap at `maxItems`;
   filter `topics`; emit `{ items, total, retrieved_at, stale? }` (the
   normalised envelope — never the raw upstream body).
4. **Fail-soft.** On a fetch error/timeout/5xx: serve the last good copy
   (from the in-process cache, or from a build-time snapshot written by the
   scaffold — §5.6) with `stale: true` and the `stale-if-error` header. If
   there is no copy at all: `502` with a typed JSON error, and the page
   renders its empty state, not a 500.
5. **Never gate.** The route is public; the publication gate (165) must not
   cover it — a published wire is not a preview.

**The route is the only fetch target in the runtime.** The page never talks to
`nugl.ai` directly; the CSP `connect-src` stays `'self'`.

### 5.3 The render seam — SSR page + island

Two ways a page consumes a feed, both using the same route:

- **SSR page** (managed only): `/news` is `render = 'ssr'` and fetches the
  route server-side at request time, so the wire is in the HTML for crawlers
  and JS-off visitors. This is the shape NUGL needs: `/news` is a public SEO
  surface whose current prerender is an *empty shell*.
- **Island** (any tier): a small client component hydrates the list from
  `/api/<name>` after load — for a home-page "fresh cover" that must not cost
  the SSR path. TTL + `stale-while-revalidate` means the island is a cheap
  re-render, not a cold fetch.

The home page's "fresh cover" is the *featured pick*: the island reads the
same route and picks one item (the first, or a stable hash of the day). There
is **one** read path, not two.

### 5.4 Freshness model — three clocks, named

| Clock | Where | Effect |
|---|---|---|
| `ttl` (300 s) | in-process cache + `max-age` | re-fetch cadence |
| `stale-while-revalidate` (4×) | CDN | serve stale while the origin revalidates |
| `stale-if-error` (24 h) | CDN | absorb an upstream outage |

The page shows **which** state it is in (`live` / `stale` / `fallback`) from
the envelope's `retrieved_at` / `stale` fields — the "never silently
truncate" rule applied to freshness: a stale wire is labelled, not hidden.

### 5.5 Images from the wire

`image_url` is frequently `null` and otherwise a **publisher CDN** host
(`images.mktw.net`, `cdn.cointelegraph.com`, …). Two rules:

- **Do not localise wire images at build time.** They are not the site's
  content, they change with the feed, and downloading them at build time
  couples the build to a third-party CDN.
- **Allow the hosts explicitly.** `imageHosts` → the template's CSP
  `img-src` (and the Astro Image remote allowlist if an `<Image>` is ever
  used for a wire item). An `image_url` whose host is not allow-listed
  renders the **text-only** card — never a broken image and never a
  hotlink to an unlisted host.

A wire item with no image (the common case — 112 items, many `null`) is a
**text card**; the feed's own `publisher_name` is the attribution.

### 5.6 A build-time snapshot as the zero-state (optional)

A managed site can still have a **feed snapshot** written by the scaffold
(`src/content/<name>.snapshot.json`) captured at build time: it is only the
*last known* copy, served when the runtime has never fetched successfully. It
is **not** a content collection (never in `getCollection`, never a page), it
is the runtime's zero-state — so a first request after a deploy never shows an
empty wire.

This is the 139 materialized-snapshot discipline reused at a different grain:
snapshot the *shape*, never the *frame*.

### 5.7 What does **not** change

- **No new collection.** The wire is not `getCollection` data, not in the
  sitemap, not in `llms.txt`, not in search's Pagefind index (unless a
  later proposal says so).
- **No build dependency.** A feed outage never fails `npm run build`.
- **The static tier is untouched.** A static profile with `feeds` fails
  closed at scaffold with a message naming the managed tier (135).
- **CSP stays `'self'`**; the proxy is the only network boundary.

---

## 6. Scope

### 6.1 In scope

| # | Deliverable | File(s) |
|---|---|---|
| 1 | `ForgeFeed` type + `SiteProfile.feeds` | `lib/types.ts` |
| 2 | Scaffold: managed-only assert, emit `/api/<name>` route, CSP `img-src`, snapshot, manifest | `lib/scaffold.ts` |
| 3 | Route handler (allowlist, TTL cache, timeout, cap, projection, fail-soft) | generated from `templates/blog/src/pages/api/_feeds.ts` |
| 4 | SSR render seam + island (`FeedList` / `FeedCard`) | template |
| 5 | `verify --feeds` gate (route answers, `Cache-Control` present, no upstream URL in HTML, `imageHosts` respected, stale fallback) | `lib/feed-audit.ts` |
| 6 | MCP read tool `feed_get` (read-only) + `feed_list` | `mcp/` |
| 7 | Docs + `sites/nugl.json` example | `docs/`, `sites/` |

### 6.2 Out of scope (recorded)

- Search over the wire — Pagefind indexes the built site; a wire search is a
  separate proposal.
- Consent/tracking for the feed (the beacon is 130's problem).
- A write surface (subscribe, newsletter) — that is the forms bridge.
- A managed-site MCP `/mcp` publication — that is 182/216.

### 6.3 Acceptance criteria

1. A profile with `feeds` on the **static** tier fails closed at scaffold with a
   message naming `deploy.runtime: managed`.
2. A managed site builds **without** network access to the feed (the snapshot
   is optional, the build is not blocked).
3. `GET /api/wire` on a managed build returns the projected envelope;
   `Cache-Control` carries `max-age`, `stale-while-revalidate`, `stale-if-error`;
   the upstream URL appears **nowhere** in the HTML.
4. With the upstream forced to fail, `/api/wire` still returns the last good
   copy with `stale: true` and the page renders it, labelled.
5. With no copy at all, `/api/wire` returns `502` and the page renders its
   empty state — never a 500.
6. An `image_url` whose host is not in `imageHosts` renders a text-only card.
7. `verify --feeds` fails when: the route 404s, `Cache-Control` is missing, a
   non-allowlisted host appears in the rendered HTML, or the HTML contains the
   upstream origin.
8. Existing profiles are byte-compatible — `feeds` is optional.

### 6.4 NUGL application (the driver, not the generic)

- **Source:** `staging.nugl.com` (`posts` + `pages`), the 537-post corpus —
  with the Under Construction plugin off and an application password in `.env`.
- **Feeds:** the one `wire` entry above.
- **Design language:** from the new `nugl.com` React front end (Proposal 098
  `design_analyze`) — the Elementor `home-v2` is the old theme, not the target.
- **Remaining decisions for the NUGL run** (not this proposal's to make):
  the WordPress post body vs the `/api/v1` normalised field set (reading
  minutes, `is_sponsored`, `has_video`), and the redirect map for the ~549
  legacy slugs the new routes no longer serve.

---

## 7. Phases

| Phase | Deliverable | Status |
|---|---|---|
| **0** | This proposal + research file | draft |
| **1** | `ForgeFeed` type + scaffold assert (managed-only) + emit route + tests | planned |
| **2** | Route handler: cache, timeout, cap, projection, fail-soft + tests | planned |
| **3** | Template: SSR `/news` + `FeedList`/`FeedCard` island + text-only fallback | planned |
| **4** | `verify --feeds` gate + `feed_get` MCP tool | planned |
| **5** | `sites/nugl.json` + the NUGL run (design pass, corpus, redirects) | planned |

Phase 1 is deliberately the smallest change that makes a feed **expressible and
safe**: nothing changes for existing profiles; a mis-configured feed fails
loudly instead of shipping a page that silently fetches a third-party origin.

---

## 8. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Upstream changes shape or disappears | Fail-soft to the snapshot; `verify --feeds` fails the build's *gate*, not the build |
| Upstream adds a CORS restriction | Irrelevant — the proxy is the only consumer; the page never fetches the origin |
| Upstream is slow | 5 s hard timeout; `stale-while-revalidate` means the visitor never waits on it |
| Feed items are unsafe HTML | The envelope carries **text only**; the template escapes every field (`set:html` is never used for feed data) |
| A publisher image host is unlisted | Text-only card (never a hotlink) |
| The wire is mistaken for site content | Not a collection, not in sitemap/`llms.txt`/search; the snapshot is a zero-state, not a collection |
| A feed is declared on a static tier | Fail-closed at scaffold (AC-1) |

---

## 9. Open questions

1. **Per-feed vs per-item cache.** One TTL on the whole feed (proposed) or a
   per-topic fragment TTL? (The upstream fan-out is per topic — 3.1 — so a
   fragment cache is possible later.)
2. **The `envelope` shape.** Should `/api/v1/wire`'s operational metadata
   (`mode`, `retrieved_at`, `last_good_at`, `partial`, `failed_topics`) be a
   first-class part of the forged envelope, or stay opaque? (Proposed:
   first-class — the "live/stale" label is the point.)
3. **Where the snapshot lives** — `src/content/<name>.snapshot.json` (proposed)
   vs `nvoos.json`'s manifest.
4. **Search over the wire** — deferred to a separate proposal (see §6.2).
5. **NUGL's corpus decision** — the WordPress body vs `/api/v1` field set
   (§6.4) is a prerequisite for the NUGL run, not for this proposal.
