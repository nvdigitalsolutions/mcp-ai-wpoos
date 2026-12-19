# 201 — SEO head audit: derived metadata, Yoast readiness

| | |
|---|---|
| **Status** | Fixed 2026-12-12 (pass 015); sidecar gap open |
| **Depends on** | 131 (SEO head facts), 139 (media repair), 200 (events) |
| **Affects** | `Base.astro` (site + forge template), `ArticleView`, events routes, build pipeline |
| **Related** | `lib/wp-loader.ts` `SEO_SIDECAR_FIELDS`, `nvoos-forge-bridge` |

## Context

Reported: the forged site's SEO "does not look enhanced or using Yoast".

Investigated before changing anything. Three separate problems, only one of
which is about Yoast.

## Findings

### 1. The source has no SEO plugin at all

```text
GET /wp-json/  →  namespaces: 10, none matching yoast|rank|seo|schema
plugins/       →  no yoast, rank-math, all-in-one, squirrly
```

There is nothing to read. Every title, description, share image and structured
node on the site is **derived** from post data (title, excerpt, featured image,
categories, dates). That is not a bug, but it does mean editorial control over
SEO copy does not exist on this source today.

### 2. The forge can read Yoast — the bridge cannot expose it

`lib/wp-loader.ts` already carries the contract:

```ts
export const SEO_SIDECAR_FIELDS = [
  'id', 'slug',
  'rank_math_title', 'rank_math_description', 'rank_math_canonical_url',
  'rank_math_robots', 'rank_math_facebook_title', 'rank_math_facebook_description',
  'rank_math_facebook_image', 'rank_math_twitter_title', 'rank_math_twitter_description',
  'rank_math_twitter_image',
  'yoast_head_json',
];
```

A profile opts in with `"seoFrom": "/wp/v2/posts/seo"`. NUGL has
`seoFrom: ""` because there is no plugin to read — and, decisively,
`nvoos-forge-bridge` (0.6.1) registers colours, forms, gate, health, media and
rebuild routes but **no SEO sidecar**. So even with Yoast installed, `seoFrom`
would 404 and the loader would warn and fall back. The capability is
unreachable in practice.

### 3. Three real head bugs

Found by reading the deployed artifact, not the source:

| Bug | Evidence | Cause |
|---|---|---|
| `og:image`, `twitter:image` and `BlogPosting.image` pointed at `http://127.0.0.1:8097/...` | on every story, in `dist` **and** the mirror artifact | `localize-media.mjs` rewrites them, but the build wrapper ran **`astro build` only** — no `localize-media`, no `postbuild`, no Pagefind |
| `<link rel="canonical" href="/events/kushstock-2021/">` (relative) | events leaves, added in pass 014 | `Base.astro` used a passed canonical verbatim |
| `og:type` = `website` on articles | every story | `ArticleView` never passed a type; only source facts could set one |

The first is the serious one: a social share of any story advertised a
`127.0.0.1` image, and the JSON-LD image was equally wrong.

## Fixes shipped (pass 015)

1. **Build pipeline.** `.nugl-work/build.cmd` now runs `npm run build` (render →
   `repair-wp-media-urls` → `localize-media` → `fallback-failed-media` →
   `postbuild` → Pagefind) with `ASTRO_SITE` set. The localiser needs
   `ASTRO_SITE` to emit an absolute public URL; without it the social image is
   left untouched. **This is the root cause and the one that mattered.**
2. **Canonical normalisation** in `Base.astro` (site and forge template):
   `new URL( canonical, Astro.site ?? Astro.url.origin )` — a path-shaped
   canonical becomes absolute; an absolute one is unchanged.
3. **`ogType` prop + article facts.** `Base` accepts `ogType` and `article` and
   emits `article:published_time`, `article:modified_time`, `article:author`,
   `article:section`. `ArticleView` passes `ogType="article"` with the
   published date, author and primary category; events leaves do the same.
4. **Events share images.** The hub and leaves now pass an og image (lead
   dispatch), so `twitter:card` upgrades from `summary` to
   `summary_large_image`.

## Verification

| Page | canonical | og:type | og:image | twitter:card | JSON-LD |
|---|---|---|---|---|---|
| story | `https://nugl.com/…/` | `article` | `https://nugl.com/media/…jpg` | `summary_large_image` | Org, WebSite, BreadcrumbList, BlogPosting (image local) |
| event leaf | `https://nugl.com/events/kushstock-2021/` | `article` | `https://nugl.com/media/…jpg` | `summary_large_image` | as above |
| event hub | `https://nugl.com/events/` | `website` | `https://nugl.com/media/…jpg` | `summary_large_image` | — |

Full pipeline build: 775 pages, Pagefind indexed 775 pages / 19,469 words.
Mirror `site/nugl` build `local-2026-12-12-765-seo-015`.
Forge tests: `tests/seo-head.test.ts` locks the three head rules (13 SEO tests
pass).

## What is still missing (needs a decision)

1. **Bridge SEO sidecar.** Add `GET /wp/v2/<type>/seo` returning
   `SEO_SIDECAR_FIELDS` for each public type, then set `"seoFrom"` in the
   profile. Without this the Rank Math/Yoast reader cannot ever fire.
2. **Install an SEO plugin on the source** if editors want to control titles and
   descriptions. Today the site's derived titles are reasonable
   (`<page> — NUGL`) and descriptions are excerpt-derived; that is the ceiling
   without a plugin.
3. **Author on `BlogPosting`.** `ArticleView` passes `author` to the graph but
   the emitted node omits it; wire it (schema.org allows `Person` or
   `Organization`).
4. **`VideoObject`** for filmed events once a true upload date exists (200 §
   follow-ups).
