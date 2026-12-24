## Template endpoints and the deploy-branch README (2026-11-09)

Mirror branches are force-pushed every build, so a README there must be a
**build artifact** (`src/pages/README.md.ts` → `dist/README.md`), never a
hand-written file. Two traps when adding a template endpoint: `nvoos.json`
**omits keys when they are unset** (`tracking`, `collections[].kind`), so the
inferred JSON type must be read through an all-optional shape cast via
`unknown`; and `getCollection` is typed per preset, so `'products'` is a type
error on a blog-only site — widen the accessor and keep it in a `try`.

Full notes: `reference/template-endpoints.md`.

A one-pager's `shape` is a profile SETTING (`profile.shape`), not the
`--inventory` verdict; the sanitizer strips `id` unless it is explicitly
allowed, and that is what anchors ride on. Full notes:
`reference/site-shape-and-anchors.md`.

## Extra (CPT) collections get routes (2026-11-09)

Any collection beyond `posts`/`pages`/`products` is a CPT: the scaffold
generates a `/<basePath>/` route pair, keeps it through every preset, and
emits it in sitemap/llms. The source needs `show_in_rest`. Notes:
`reference/cpt-collections.md`.

## Proposal 139 — media localization (2026-11-09)

Moved to [`reference/media-localization.md`](reference/media-localization.md) — content unchanged
(split out 2026-11-17 to keep this file under Zed's load limit).

## Gated uploads — a remote image that answers text/html (2026-12-22)

A source behind a holding page / login wall answers `200 text/html` for
`/wp-content/uploads/…` (staging.nugl.com's Under Construction plugin gates
every non-`/wp-json` path, uploads included). Astro's `inferSize` then throws
`NoImageMetadata` and aborts the WHOLE build at the first gated image. The
fix is a build-time content-type probe: `templates/blog/src/lib/image-host-probe.ts`
(`probeRemoteImage`, memoized once per URL per process) is awaited by
`SmartImage.astro` before `<Image>`; a definitive non-image content-type
renders the plain `<img>` fallback and warns once, a transient probe failure
is "unknown" (never strips a real image), and `NVOOS_FORGE_IMAGE_PROBE=off`
disables it. The probe also reads the image head (ranged GET, bounded by a
15 s timeout) and returns its dimensions so `<Image width height>` needs no
`inferSize` — see the Section landings section for the `inferSize` abort.
The post-build localizer applies the same rule
(`isImageContentType` in `media-localize-lib.mjs`: a non-image answer in an
image context is a failed download, not `<hash>.jpg` HTML). The fixture
reproduces the shape with `WP_FIXTURE_GATE=holding WP_FIXTURE_GATE_UPLOADS=holding`
(`/wp-content/uploads/*` behind the holding page); the e2e leg
**`forge e2e — gated uploads build`** asserts the build exits 0, the post
detail keeps the plain `<img>` URL, and the log names the rejected URL.

## Flat post routes — `routes.posts: "flat"` (2026-12-22)

A source whose permalinks are flat (`/%postname%/`, e.g. NUGL: staging and
the new nugl.com SPA both serve `/<slug>/`) opts into the source's URL shape:

```json
"routes": { "posts": "flat" }
```

Default stays `id-slug` (`/posts/<id>/<slug>/`); the manifest emits `routes`
only for flat, so existing profiles are unchanged. Pure helpers live in
`lib/post-routes.ts` and the template copy `templates/blog/src/lib/post-routes.ts`
(`postPath`, `postRouteParts`, `postMarkdownPath`, `remapPostRedirectTarget`).
In the template, `[slug].astro` is a dispatcher (`PageDetail.astro` /
`PostDetail.astro`) and owns the flat post (the dynamic segment out-prioritises
`posts/[...parts]`, which returns `[]`); `[slug]/index.md.ts` serves the flat
markdown. Sitemap, feed, llms.txt, redirects, both index pages and the
post/markdown routes read the shape. A stored/operator redirect whose target
still carries `/posts/<id>/<slug>/` is remapped to `/<slug>/` (a 301 to a 404
otherwise). `assertFlatPostRoutes` runs before `forge forge` and on `--check`:
a flat slug colliding with a page (`<slug>/`), a template route
(`RESERVED_FLAT_POST_SLUGS`), or a duplicate post slug fails with the full
list. `verify`'s `route keys` gate reads the shape too. The fixture e2e leg
**`forge e2e — flat post routes`** pins it. NUGL: `sites/nugl.json` opts in
(536 post slugs, no collision; `redirects.json` 0 rows — URL preserved).

## Section landings — `/section/<topic>` (2026-12-22)

A design with topic landing pages (NUGL: `business`, `culture`, `wellness`,
`grow`, `recipes`) declares them on the profile:

```json
"sections": [
  { "slug": "recipes", "category": "cooking", "title": "Recipes", "description": "…" }
]
```

`slug` is the public `/section/<slug>/` segment, `category` is the **WP
category slug** the landing filters posts by (NUGL's `recipes` maps to the
source's `cooking`). `lib/scaffold.ts` normalizes `declaredSections` (throws on
`RESERVED_SECTION_SLUGS`), emits `sections` in the manifest only when
non-empty and prunes `src/pages/section` when the profile declares none.
`templates/blog/src/pages/section/[section].astro` builds every landing from
`manifest.sections`; it filters posts by `post.data.categories.includes(category)`
and renders the list with `postPath(post, postShape)` (flat `/<slug>/` on a
flat profile); `section/[section]/index.md.ts` is the markdown variant;
sitemap adds `/section/<slug>/` and `llms.txt` a Sections block.

**Category slugs need `_embedded['wp:term']`.** A wp/v2 entry's own
`categories` field is an array of term **IDs** — the landing needs slugs.
`extractCategorySlugs(entry)` reads `_embedded['wp:term']` (only
`taxonomy: 'category'` terms). **Gotcha:** WordPress only attaches `_embedded`
when `_links` is in `_fields` — with `_fields` pruning + `_embed=1` but no
`_links` the payload is absent (probed 2026-12-22); `WpClient.fetchAll` now
appends `_links` and `_embedded` to `_fields` whenever `embed` is on. JSON-LD
uses the supported `WebPage` kind (`CollectionPage` is not a `jsonLdFor`
kind).

**Image probing now returns dimensions too (the `inferSize` abort).**
`astro`'s `inferRemoteSize` streams a remote image with no timeout and no
retry; one slow image in a 536-post build threw
`FailedToFetchRemoteImageDimensions` and killed the build (nugl.com,
2026-12-22). `SmartImage` no longer uses `inferSize`: `probeRemoteImage` reads
the image head once (ranged GET, 15 s timeout), `parseImageDimensions` parses
JPEG SOF / PNG IHDR / GIF / WebP, and `<Image width height>` is passed
instead. No dimensions → plain `<img>` fallback (a transient probe failure
costs optimization, never the build). `WP_FETCH_TIMEOUT_MS` raises the
content-layer fetch timeout for a slow source (default stays 15 s).

**`forge e2e — flat post routes`** also declares two sections and asserts the
section HTML lists the right post at its flat URL and the sitemap carries the
route. NUGL: five landings built with their post lists (27 / 74 / 79 / 45 / 19).

### Story vocabulary + page types (Proposal 226 §1.3/§1.4)

A design's page types share ONE presentational vocabulary (never per-page
markup). The template ships the components (`templates/blog/src/components/`):
`StoryMeta`, `StoryCard`, `StoryGrid`, `PageHeader`, `PageToolbar`,
`Pagination`, `CoverStory`, `WireBand`, `SectionFeed`, `LegalPage`,
`EdibleDosageCalculator`, `Contributors`, `ShopLanding`, `NewsPage` — their
classes live in `global.css` (tokens only; the class-coverage gate would
otherwise report them inert), pinned by `tests/story-components.test.ts`.
`StoryGrid` is wired into `/posts/` and `/section/*`; `StoryCard` links through
`postPath` so the flat shape is honored. New routes: `/news`, `/shop`,
`/tools/edible-dosage-calculator`, `/contributors` (degrade gracefully when the
source has no feed / products / author names — staging blocks
`_embedded.author` with `rest_user_enum_blocked`). The design nav is data:
the full link list goes on the profile's `design.chrome.nav` (`Base.astro`
renders it; no separate Masthead). `WP_FETCH_TIMEOUT_MS` also exists as env.

**Category archive (built 2026-12-22):** a `categories` collection
(`wp/v2/categories`, `passthrough: ['parent','count']`) is CORE (the scaffold
owns the route and prunes `src/pages/category` when absent);
`src/pages/category/[...slug].astro` builds `/category/<parent-chain>/` and
filters the whole subtree (a parent lists its children; `business` = 10 pages),
paginates `/category/<path>/page/N/` (12/page). Pure helpers in
`templates/blog/src/lib/category-paths.ts`. Gotcha: Astro hoists
`getStaticPaths` out of the component — it may only call module-level imports
(no component-scope helper/const: `loadContext is not defined`).

**Designed home (built 2026-12-22):** a profile may declare a `home` block
(`SiteProfile.home` / `ForgeHome`: `{ layout, cover?, wire?, archive? }`) to
replace the blog-style front page with a composed one. `home` is emitted to
the manifest **only when declared** (byte-identical otherwise).
`layout: "nugl-wire"` renders `components/home/NuglWireHome.astro`: `CoverStory`
(band 1, the first wire item) + `WireBand` (band 2, `#wire`) + an
`home-archive` heading + `StoryGrid` (band 3, the latest `archive.limit` posts,
title from `archive.title`). `index.astro` switches on
`manifest.home?.layout === 'nugl-wire'`; the blog-style home stays the
fallback, and a `frontPage` still wins. The cover/wire bands read the SAME
feed seam as `/news` — `CoverStory` takes an optional `feed` prop and fills
itself (first item) with an inline script from `/api/feed/<name>`, `WireBand`
reuses `FeedIsland`; one read path, the build never depends on a feed (the
archive band renders with the feed down). A feed band referencing an
undeclared feed fails the scaffold. Set `design.bandParity: false` on the
profile (the eca precedent) so the `bands`/`band flow` gates record `skip`,
not a 3/3 fail (the outline ids describe the page the design *replaced*).
Pinned by `tests/scaffold.test.ts` (designed home) + `tests/story-components.test.ts`
+ the e2e leg `forge e2e — designed home`.

**Content a11y (`page structure` gate, sanitizer v8):** two WordPress-body
defects fixed at the root in `lib/sanitize.ts`: an `<img>` with NO `alt`
attribute gets `alt=""` (decorative; WCAG 1.1.1 / HTML-validate H37 — default
on, `a11y.imgAlt: false` opts out), and `a11y.headingLevels: true` (opt-in on
the profile) uniformly shifts the body's headings so its shallowest becomes
`h2` (siblings preserved; a residual internal skip is clamped down one level)
— opt-in because renumbering can unseat a rebuild site's measured
`[data-section-id] h3` facts. The profile `a11y` block is serialized into the
generated `content.config.ts` `site` object and `wp-loader.ts` derives
`SanitizeOptions.a11y` from `site`. In OUR markup, `StoryGrid` now emits its own
`<h2>` (visible when a `heading` string is passed, `visually-hidden` otherwise)
so the card `<h3>`s never skip under a `PageHeader` `h1`; callers that already
render an `h2` (home archive band, `/section/*`) pass `heading={true}`.
`SANITIZE_VERSION` is 8.

**Archive index + count line + paging (Proposal 227 §A/B):** a profile opts
into the design's archive index with `routes.latest: true` — the template's
`pages/latest/[...parts].astro` serves `/latest/` (h1 `All original stories.`)
and `/latest/page/N/` (12/page, self-canonical), the scaffold prunes
`src/pages/latest` + `posts/index.astro` and `redirects.json.ts` adds the
one-hop `/posts/` → `/latest/` 301, the sitemap lists `/latest/` + its paged
URLs. `PageToolbar` is the design's **count line** (a `<p>`, not a chip
`<nav>`): `<count> stories · page X of Y` via `lib/pagination.ts`
(`paginate`, `pageCount`, `pagedPath`, `countLine`) — wired in the
`PageHeader` toolbar slot on `/latest`, `/section/*`, `/category/*`. Section
landings paginate too (`/section/<slug>/page/N/`, `lib/section-paths.ts`).
Astro gotcha: `getStaticPaths` is hoisted — `LATEST_PAGE_SIZE` /
`SECTION_PAGE_SIZE` must be imported from a module, never a component-scope
const (`LATEST_PAGE_SIZE is not defined`).

**Legal + search (Proposal 227 §C):** `PageDetail` renders legal docs
(`terms`, `terms-of-use`, `terms-of-service`, `privacy-policy`, `cookie-policy`,
`cookies`) through `LegalPage` (eyebrow, updated date, legal body); the search
page now uses `PageHeader`. Known source limits: the design's section counts
exceed our category-mapped counts (content-model difference), and staging's
`terms-of-use` body is empty (`<p></p>`).

## Tiny brochure sites — the raw-band hand layer (2026-11-20)

A four-page film-production site (one 350px wordmark stage, one 650px stage, a
white film page with a full-measure still and two credit columns) exposed a
third path beside "design renderer" and "hand-built holding page": **the
forge pipeline + a hand-owned page layer**, locked and regenerable-in-part.
The design renderer classified its hero as a CTA and demoted the `h1` to `h2`;
that is the classifier being honest about a layout that carries no sections.

- **Keep the pipeline, own the composition.** Content (`wp/v2` loader),
sanitizer, SEO head/graph, sitemap, media localization and the chrome facts
stay generated; the page composition becomes a site stylesheet + a small
`src/lib/<site>.ts` page table (layout kind, and the exact `<head>`
title/description the source's SEO plugin keeps out of REST). Then `forge lock`.
- **Render the sanitized body RAW** inside a measured stage. The sanitizer
keeps `elementor-element-<id>` classes, so the band id is recovered from the
class and re-attached with its surface facts by the page route — never
re-derived by hand.
- **The band gates addressed a `<div>` wrapper; a raw band is a `<section>`.**
`builtBandBlocks` (band-audit) and `builtBandsOf` (design/band flow) matched
`<div` only, so every raw band reported "missing from the build" while its
geometry and colour both passed. Both accept any element carrying
`data-section-id`.
- **A band must STATE its facts.** `data-section-id`, the advisory
`data-section` kind, and `background`/`padding`/`--ds-measure` inline are what
band flow, the per-band audit and the fact audit read; a stylesheet-only
surface reads as "background none". `SectionTheme` carries `kind` so the
scaffold can emit it, and the page route merges the facts into the source's tag
(sanitisation dropped them).
- **A single inline `padding` lies when the source re-pads at a breakpoint**
(the stage is flush on desktop, 25px under 768px). Leave that page's profile
section `padding` unset and keep the per-device value in CSS.
- **Nav links need separating whitespace.** `<a>A</a><a>B</a>` extracts as
`AB`: text parity then reports `projectscontact` and loses every 3-gram across
the nav (68.8% coverage on a page whose copy was byte-identical). `Base.astro`
renders the links with a literal space between them (a whitespace-only flex
item is suppressed by the spec, so the layout is unchanged).
- **`title.rendered` and `excerpt.rendered` are HTML fragments; every sink is
text.** They arrive entity-encoded, so `<title>` rendered `We Didn&#8217;t` and
`<meta name="description">` shipped a literal `<p>`. `plainText()` decodes the
title, and `excerpt` goes through the same `plainContentText()` the derived
description uses — the dek, story card, week spread, collection index and
`llms.txt` all print it as text, so an un-stripped wrapper shows up as literal
tags mid-page (535 pages on one directory). A surface that genuinely wants the
excerpt as markup has to be handed rendered HTML explicitly; do not assume the
field is safe to interpolate.
- **A body copy difference of one NBSP changes the wrap.** The source's footer
is `Productions.&nbsp; All rights reserved`; with two plain spaces the line
fits at 390px and the footer is 121px instead of 148px. Copy source strings
verbatim — normalised text hides this.
- **The source's computed header colour can be a lie.** This theme's
`<header>` computes `#ffffff` and a child layer paints the black band over it,
so `analyze --colors` records white for a header that renders black. Verify
with a screenshot/pixel sample and pin the PAINTED value. Reproducing the
white-then-cover stack to satisfy the raw computed value was tried and
reverted: the covering pseudo-element is what the gate reads, so it reports
black anyway, and it did not change the nav's antialiasing.
- **Pixel parity that is not zero is still a pass** when it is explained: the
WebP re-encode of a hero still measured mean 2.8/255 channel delta (p99 = 9,
max 25) and the source's grayscale nav AA costs 0.07% of the desktop page.
Record the source screenshots (`--pixel-record-source`) and set a site
threshold with the reason, rather than dropping the gate.
- **A very small site can pass 18/19 gates.** The remaining advisory is class
coverage — a raw band keeps the vendor's class names without restating its
stylesheet, which is the point of the path.

