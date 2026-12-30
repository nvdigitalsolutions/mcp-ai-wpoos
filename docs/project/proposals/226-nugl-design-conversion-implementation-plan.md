# Proposal 226 — Implementation plan: converting the staged NUGL forge into the `nugl.com` design build

> Companion to [223](./223-forge-live-wire-third-party-feed-implementation-plan.md)
> (§8b Phase 7 — the NUGL conversion), [096](./096-astro-forge-wp-generator-mcp-proposal.md)
> (the forge), [114](./114-forge-design-rebuild-proposal.md) (design rebuild),
> [098](./098-astro-forge-design-import-proposal.md) (design import) and
> [165](./165-forge-maintenance-mode-parity-eca-runbook.md) (the publication gate).
>
> Status: **planned** (2026-12-22). This plan finishes Phase 7 from §8b.6:
> the design, profile, routes, sections and feed are already built and
> verified; what remains is the **front page**, the **bands gate**, the
> **corpus decision** and the **deploy**.

---

## 0. What we are actually doing (so no step is misread)

| Role | Source | Notes |
|---|---|---|
| **Design** | `https://nugl.com` (React SPA) | the *new* look: accent `#c2ff36`, ink `#171916`, surface `#ffffff`, Manrope display/body, compact rhythm. Never `home-v2` / the old Elementor theme. |
| **Content** | `https://staging.nugl.com` (WordPress) | 536 posts + 36 pages, flat `/<slug>/`; categories `business`, `culture`, `wellness`, `grow`, `cooking`. |
| **Live wire** | `https://nugl.ai/api/news` (via the forge feed route) | 112 items, 300 s TTL; a *runtime* feed, never a collection. |
| **Target** | `https://nodejs-1695560-6832307.cloudwaysnodeapps.com` | the managed forge site of `staging.nugl.com`, currently the *old theme* behind a `coming-soon` gate. |

So the sentence for every step below is: **build `nugl.com`'s design over
`staging.nugl.com`'s content, keeping the live wire, and deploy that over the
existing managed app.** The design is *rebuilt* (tokens + composition), the
content is *loaded* (WP REST), and the wire is *fetched at runtime* — three
separate seams, and the plan never lets one bleed into another.

### 0.1 Already done (do not redo — verify, don't rebuild)

- flat post routes (`routes.posts: "flat"`): posts at `/<slug>/`, `redirects.json`
  **0 rows**, sitemap/feed flat — the source URL shape is preserved, so the
  only 301s left are genuine legacy slugs.
- `/section/<topic>` (5 landings, `SiteProfile.sections`, category-slug
  filtering via `_embedded['wp:term']`, `_links` + `_embedded` in `_fields`),
  sitemap + `llms.txt` entries.
- the `wire` feed (route + SSR page/island + `verify --feeds` + e2e).
- `design` block (098 pass from `nugl.com`), `tokens` WCAG overrides.
- `inferSize` abort fix (dimension-probing `image-host-probe.ts` →
  `<Image width height>`, plain fallback on unknown).
- build: managed/SSR, 583 pages, `astro check` clean; `forge verify --feeds`
  0 fail, 0 warn.

Everything below builds on these; none of them changes them.

---

## 1. The one real gap: the front page is not designed

`verify`'s **`bands`** gate fails 3/3. The reason is structural, not a bug in
the gate:

- the `design` block declares the `nugl.com` home's **3 bands** —
  `046ffb4` (cover story), `81c7c3f` (the live wire, `#wire`), `046ffb6`
  ("From the NUGL Archive" story grid) — `bandSource: "outline"`.
- the template's `/` currently renders from a WordPress **front page body**
  (there is none in the profile: `frontPage` is unset) or the blog-style home.
  So nothing on the built `/` carries those 3 band ids ⇒ the band-flow gate
  reports all 3 **dropped**.

This is exactly the eca.directory precedent (2026-11-29): a site whose front
page is **hand-designed** sets `design.bandParity = false` and the band gate
is recorded as `skip` ("hand-designed front page") instead of comparing
against an outline the build deliberately replaced. NUGL is the same shape,
but with one difference that decides the approach: the three bands are
**composed from live data** (the wire feed + the latest posts), not from a
WordPress page body — so they have to be *rendered by the template*, not
read from a page.

**Decision (recommendation):** build a **designed NUGL home** in the
template (a `home` template variant, gated by the profile) rendering exactly
those 3 bands from real data, and set `design.bandParity = false` because the
measured `nugl.com` outline is the *thing we rebuilt*, not a page the build
must match id-for-id.

### 1.1 What the three bands are (measured from nugl.com, 2026-12-22)

| Band | Source selector | Content | Rendered from |
|---|---|---|---|
| 1 | `section.cover.cover-wire` (`aria-label="Cover story"`) | top wire item: eyebrow "On the wire · AI & tech", title, publisher + date, "Read at TechCrunch" link | the **wire feed** (latest item) |
| 2 | `section.live-section#wire` | "The world, in motion." + a list of live items | the **wire feed** (the list) |
| 3 | `section.section` | "From the NUGL Archive" + 9 story cards (eyebrow, title, excerpt, meta) | **posts** (latest N) at flat `/<slug>/` |

None of the three is a WordPress page body; all three are data-driven. That
is why a designed home (not a `frontPage` body) is the right shape.

### 1.2 How the designed home is built (the generic seam, not a NUGL hack)

The template already has the pieces: `DesignRenderer` (for builder bodies),
the design tokens (`src/lib/design.generated.ts`), the feed route/island
(`FeedList`/`FeedIsland`) and the post list (`postPath`). The new piece is a
small **home template** chosen by the profile:

1. **Profile** — a `home` block (new, optional, byte-compatible when absent):
   ```json
   "home": {
     "layout": "nugl-wire",
     "cover": { "source": "feed", "name": "wire" },
     "wire": { "source": "feed", "name": "wire" },
     "archive": { "source": "posts", "limit": 9, "title": "From the NUGL Archive" }
   }
   ```
   `layout` picks a named home composition; the default remains the current
   blog-style home (no behaviour change for any existing profile).
2. **Scaffold** — when `home.layout` is declared, emit
   `src/components/home/<layout>.astro` (or a single `Home.astro` with a
   `layout` switch) and wire `index.astro` to it. Keep the generated files
   **text, not templates** (the forge emits source, per §1 ground rule 7 of
   223). Prune the home variant when no `home` block is declared (the same
   budget rule as `/section`).
3. **Data seams** — the home reads *only* the same two seams the rest of the
   site uses:
   - **posts**: `getCollection('posts')`, sorted by date, sliced to
     `archive.limit`, each link via `postPath(post, postShape)` (flat).
   - **wire**: the **SSR feed seam** (`feed.render: 'ssr'` → the `/feeds/<name>/`
     page or the `FeedList` island over `/api/<name>`), never a second fetch
     path. The cover band reads `items[0]`; the wire band reads `items[1..n]`.
   - The home must render **without the feed** (feed down → the archive band
     still renders; the cover/wire degrade to their empty state). The build
     never depends on a feed (223 §1 rule 2).
4. **No second content source.** The archive band must not read `nugl.ai`;
   only the feed route does. The home is a *consumer* of the feed seam, never
   a fetcher.
5. **`verify`** — with `home.layout` declared, `design.bandParity = false`
   (documented on the profile, as eca does) so the band gate records `skip`
   ("hand-designed front page") instead of failing on the 3 outline ids.
   The other gates (language, tokens, nav anchors, facts, page structure,
   route keys, SEO, feeds) still run.

Open question for the implementation (decide in Phase 2, not now): whether
the home variant is a *new* file emitted by scaffold or a *switch inside the
existing* `index.astro`. Recommendation: **a switch inside `index.astro`**
keyed on `manifest.home?.layout` — one file to maintain, the blog-style home
stays the fallback, and the existing index tests keep passing for profiles
without a `home` block.

---

### 1.3 The full page-type inventory (the design includes ALL of these)

The `nugl.com` design is not just the home. Its sitemap (582 locs, 2026-12-22)
and the nav expose the complete inventory below. Every type must be built in
the forge; **the page types marked ❌ do not exist in the template today** and
are created in Phase 2. The existing types (✅) only need the new design
components layered in, not a new route.

| # | Page type | nugl.com route(s) | Source | Template today | Status |
|---|---|---|---|---|---|
| 1 | **Home** | `/` | wire feed + posts | designed home (`home.layout: nugl-wire`) | ✅ (**2b**, 2026-12-22) |
| 2 | **Latest (archive index)** | `/latest` | posts | `latest/[...parts].astro` (paginated) | ✅ (**227 §A**: `/latest/` + `/latest/page/N/`, `routes.latest`) |
| 3 | **Post detail** | `/<slug>/` (flat) | posts | `PostDetail.astro` | ✅ (already flat) |
| 4 | **Section landing** | `/section/<topic>/` (5) | category slug | `section/[section].astro` + `/page/N/` | ✅ (**227 §B**: paged, count line) |
| 5 | **Category archive** | `/category/<…>/` (27, incl. nested `business/industry`, `wellness/cooking`) | WP categories | — | ✅ **built** — `categories` collection (parent chain) + nested route `/category/<path>/`, subtree filter + pagination (`/page/N/`); sitemap lists the 27 nested paths |
| 6 | **News wire page** | `/news` | wire feed (SSR) | `NewsPage.astro` + `FeedIsland` | ✅ (2c) |
| 7 | **Shop** | `/shop` | — | `ShopLanding.astro` (design landing; no Woo in the staging source) | ✅ (2c) |
| 8 | **Tools — edible dosage calculator** | `/tools/edible-dosage-calculator` | client island | `EdibleDosageCalculator.astro` | ✅ (2c) |
| 9 | **Contributors** | `/contributors/` | WP users / authors | `Contributors.astro` | ⚠ route built; source blocks `_embedded.author` (401 `rest_user_enum_blocked`) ⇒ renders the notice |
| 10 | **Static page — About** | `/about/`, `/about-our-publications/`, `/contact/` | pages collection | `PageDetail.astro` | ✅ (pages) |
| 11 | **Advertise** | `/advertise` | static page body | `PageDetail.astro` | ✅ |
| 12 | **Legal pages** | `/terms`, `/privacy-policy`, `/cookie-policy` | pages collection | `LegalPage.astro` | ✅ (**227 §C**: legal-slug selector in `PageDetail`) |
| 13 | **Search** | (design nav) | — | `search.astro` + `PageHeader` | ✅ (**227 §C**) |
| 14 | **404 / gated** | — | — | `404.astro`, `coming-soon.astro` | ✅ |
| 15 | **Author / contributor detail** | `/contributors/<slug>/` (if present) | WP users | — | ❌ **not built** — only when authors are browsable (blocked at the source) |

Verification of the design inventory (measured, 2026-12-22):
- fixed routes: `/`, `/latest`, `/news`, `/shop`, `/advertise`, `/terms`,
  `/privacy-policy`, `/cookie-policy`, `/tools/edible-dosage-calculator`,
  `/contributors/`, `/about`, `/about-our-publications`, `/contact`
- `/section/` × 5; `/category/…` × 27 (incl. `business/legalization`,
  `culture/science`, `wellness/cooking` — nested)
- every content page carries the shared chrome: `masthead` (brand, tagline,
  `primary-nav`) + `page-header` (eyebrow, `page-toolbar`) + `story-grid` /
  `story-card` (`category`, `card-excerpt`, `tiny-meta`) + `pagination` +
  `footer-bottom`; section pages add `section-feed` + `ssr-feed`
- the shop page in the design is a **design landing** (no Woo in
  `staging.nugl.com`); the calculator is a **client island** (`ssr-feed`
  style SSR shell).

**Category archive (built 2026-12-22):** the profile declares a `categories`
collection (`wp/v2/categories`, `passthrough: ['parent','count']`), the
scaffold treats `categories` as a **core** collection (template owns the route;
the generic extra-collection pair is not emitted; `src/pages/category` is
pruned when absent), and `src/pages/category/[...slug].astro` builds one archive
per term: the path is the **whole parent chain** (`business/economics`), the
page filters the **whole subtree** (a parent lists its children — `business`
= 10 pages / 109 stories), and pagination is nested (`/category/<path>/page/N/`,
12 per page — crawlable on a static tier). Pure helpers live in
`templates/blog/src/lib/category-paths.ts` (`categoryPathOf`, `subtreeIds`,
`subtreeSlugsOf`, `postInSubtree`, `paginate`, `CATEGORY_PAGE_SIZE`).
**Astro gotcha:** `getStaticPaths` is hoisted out of the component scope — it
may only call module-level functions, never a component-scope helper or const
(the first build died `loadContext is not defined`; the fix moves every helper
into `category-paths.ts`).

---

### 1.4 New components to create (the design vocabulary)

These are the components the design's pages share. Creating them once and
reusing them across the page types above is the whole point — a new page type
is a route + a data query + these components, not a new visual language.

| Component | Purpose | Used by |
|---|---|---|
| `Masthead.astro` | brand mark, tagline, primary nav (`primary-nav`) — the shared chrome; the template's `Base.astro` owns `head`, this owns the visible top bar | all pages |
| `PageHeader.astro` | eyebrow + H1 + **`PageToolbar`** slot (filters/sort) | latest, section, category, news, shop, legal |
| `PageToolbar.astro` | the filter/sort chip row in the page header | latest, section, category |
| `StoryGrid.astro` | responsive grid of story cards | home archive, latest, section, category, search |
| `StoryCard.astro` | `story-card` (eyebrow, title, excerpt, `tiny-meta`, image) — already exists as a **post card** variant | StoryGrid consumers |
| `StoryMeta.astro` | `tiny-meta` (author, date, read-time) | StoryCard, post detail |
| `Pagination.astro` | `pagination` (prev/next, page count) | latest, section, category |
| `WireBand.astro` | the `#wire` live band: SSR shell + `FeedIsland`/`FeedList` (already exists) + heading "The world, in motion." | home band 2, `/news` |
| `CoverStory.astro` | the `cover cover-wire` band: eyebrow, headline, publisher, "Read at …" link | home band 1 |
| `SectionFeed.astro` | the `section-feed` + `ssr-feed` wrapper (the section landing's feed shell) | `/section/<topic>/` |
| `LegalPage.astro` | `legal-page` (eyebrow, `legal-updated`, `legal-body`, `legal-addresses`, `legal-emails`) | terms, privacy, cookie |
| `EdibleDosageCalculator.astro` | the calculator island (`client:load`): THC + CBD dosage input → result; no build-time fetch | `/tools/edible-dosage-calculator` |
| `Contributors.astro` | contributor list (avatar, name, role, links) | `/contributors/` |
| `ShopLanding.astro` | the `/shop` design landing (featured products / storefront link) | `/shop` |
| `NewsPage.astro` | the `/news` wire page (feed list + "read at" links) | `/news` |

**New routes to create (Phase 2):**

| Route | Data | Notes |
|---|---|---|
| `/category/[...slug]/` | WP categories (nested: `business/industry`) | reuse `PageHeader` + `PageToolbar` + `StoryGrid`; category path from the WP taxonomy (the staging source exposes `/category/…` archives — the forge maps them; see the 223 §8b flat-route work for the URL-shape rule) |
| `/contributors/` | WP users (`wp/v2/users` — via the profile's collection or author fields) | `Contributors.astro` |
| `/tools/edible-dosage-calculator/` | none (client island, after the client's script) | `EdibleDosageCalculator` |
| `/shop/` | products (if Woo) or a design landing (no Woo ⇒ design landing) | `ShopLanding.astro`; keep it out of the sitemap if there are no products |
| `/news/` | the `wire` feed | the SSR feed seam (already shipped); restyle to `NewsPage` |

**Design chrome (must be part of `Base.astro`):** the masthead + primary
nav (`NUGL ®`, section links, shop/news), footer (`footer-bottom`), and the
`story-grid` spacing rhythm come from the design tokens already in
`sites/nugl.json` (`design.chrome.nav` + `navStyle` `#c2ff36`, `chromeSize`),
so the components read those tokens and stay themeable.

**Definition of done for the page-type coverage:** every row in §1.3 renders
at the right URL with the design chrome, the `forge verify --minimal` gates
pass (language, tokens, nav anchors, route keys, page structure), and a
sitemap lists the types the design exposes (latest, sections, categories,
news, tools, contributors, legal).

### 1.5 The `page structure` (a11y) gate — fixing the pre-existing defects

The gate was advisory at 164 defects across 668 pages. Two sources, both
fixed at the ROOT rather than waived:

| Defect | Cause | Fix |
|---|---|---|
| `<img>` with no `alt` attribute | WordPress content images omit it | `lib/sanitize.ts` (v8): `img` transform adds `alt=""` when the attribute is absent (WCAG 1.1.1 / HTML-validate H37 — never omit; empty = decorative). An existing `alt` is untouched. **Default on** (`a11y.imgAlt: false` opts out). |
| `h1 → h3` heading-order skip | the WP post body starts at `h3`/`h4` under the template's `<h1>` title | `lib/sanitize.ts` (v8): `headingLevels` — a UNIFORM shift so the body's shallowest heading becomes `h2` (sibling structure preserved, unlike a per-tag "never skip" renumber), a residual internal skip clamped down one level. **Opt-in** (`a11y.headingLevels: true` on `sites/nugl.json`): renumbering changes the `hN`, so a design-rebuild site with measured `[data-section-id] h3` facts keeps it off. |
| `h1 → h3` in OUR template | `StoryCard` titles are `h3` under a `PageHeader` `h1` with no `h2` between (`/posts/`, `/category/*`) | `StoryGrid` emits its own `h2` (visible when a `heading` string is passed, `visually-hidden` otherwise); callers that already render an `h2` (home archive band, `/section/*`) pass `heading={true}` to suppress the duplicate. |

The profile seam: `SiteProfile.a11y` → serialized into the generated
`content.config.ts` `site` object → `wp-loader.ts` derives `SanitizeOptions.a11y`
from `site` (no extra plumbing). `SANITIZE_VERSION` bumped 7 → 8.

**Result on NUGL (2026-12-22):** `page structure` → **✓ 668 page(s), 0 defects**.
`verify --minimal --feeds` → **13/16 applicable gates pass, 3 skipped** (bands,
band flow, property coverage — all intended).

---

## 2. The `bands` gate — the exact outcome we want

- **Before:** `verify --minimal` → `bands` gate `fail` (3/3 dropped, outline
  ids absent from `/`).
- **After:** `verify --minimal` → `band flow` + `bands` recorded as **`skip`
  — hand-designed front page** (the eca precedent), and every other gate
  passes (language, tokens, nav anchors, facts, page structure, route keys,
  forms, font coverage, text, SEO, tracking, feeds).
- **Not** "make the gate pass": we are not faking the 3 bands into `/`. We
  are saying the measured outline describes the page that was *replaced* by
  our designed home, which is exactly what `bandParity: false` exists for.
- The scorecard should then be **13/16 applicable gates pass, 3 skipped** —
  `bands` and `band flow` (hand-designed front page) plus `property coverage`
  (no declarations to check). `page structure` now PASSES too: the pre-existing
  a11y defects were fixed at the root (§1.5), not waived.

---

## 3. Work items, in order

### Phase 0 — preconditions (unblocks everything measurable)

| # | Step | Why | Gate |
|---|---|---|---|
| 0.1 | **Make the deployed app visible.** Turn the publication gate off for the target (`forge gate-install --target <proj> --mode off`, or re-scaffold with the CMS state `off`), purge, confirm `x-nvoos-gate` is gone. | The `coming-soon` holding page hides the whole site; nothing behind it can be smoke-tested or `verify --seo`-measured from outside. | `/api/health` ok, no `x-nvoos-gate` header |
| 0.2 | **Confirm `staging.nugl.com` is readable** (gate probe `mode: off`; `wp-json` 200). | The content layer already loads from it; this only confirms the bridge stays up for the deploy. | `GET /wp-json/wp/v2/posts?per_page=1` 200 |
| 0.3 | **A WP application password** in the build env (`WP_APPLICATION_USER` / `WP_APPLICATION_PASSWORD`). | Needed for any design layer that touches `elementor_library` (401 otherwise) and for private content. | `wp-json` authenticated 200 |

> 0.1 is the only hard blocker. 0.2/0.3 are already true for our builds but
> must be confirmed on the target host path.

### Phase 1 — the corpus decision (a product call, recorded)

| # | Step | Decision |
|---|---|---|
| 1.1 | **Is the WordPress post body the canonical copy**, or do we layer the `/api/v1` normalised fields (`reading_minutes`, `is_sponsored`, `has_video`)? | **Recommendation: the WP post body is canonical.** The new `nugl.com` `/api/v1` fields are presentation hints; the 536 posts migrated from WP carry the body. Record the choice in the profile (`contentSource` note) and in this doc. Revisit only if the client wants `is_sponsored` visible. |
| 1.2 | Record the decision in `sites/nugl.json` (a comment/field) and tick §8b.6 "corpus decision recorded". | — |

### Phase 2 — the designed NUGL pages (the main build)

**2a. Shared chrome + components (§1.4)** — create the design vocabulary once:

> **Status (2026-12-22): shipped.** The 14 components exist
> (`templates/blog/src/components/{StoryMeta,StoryCard,StoryGrid,PageHeader,`
> `PageToolbar,Pagination,CoverStory,WireBand,SectionFeed,LegalPage,`
> `EdibleDosageCalculator,Contributors,ShopLanding,NewsPage}.astro`), the CSS
> vocabulary is in `global.css` (tokens only), `StoryGrid` is wired into
> `/posts/` and `/section/*`, and the nav now carries the 8 design links
> (`sites/nugl.json` `design.chrome.nav`). `astro check` 0 errors, the NUGL
> build exits 0 (583 pages), e2e flat leg green, `tests/story-components.test.ts`
> (5) pins it. **No separate `Masthead` was created**: `Base.astro` already
> renders the header/nav from `chrome.generated.ts` (one chrome, per the rule);
> the design nav data was the missing piece, not a component.

| # | Step | Files | Gate |
|---|---|---|---|
| 2a.1 | **`Masthead.astro`** (brand, tagline, `primary-nav` from `design.chrome.nav`/`navStyle`) + wire it into `Base.astro` for all pages. | `templates/blog/src/components/Masthead.astro`, `layouts/Base.astro` | `astro check` |
| 2a.2 | **`PageHeader.astro` + `PageToolbar.astro`** (eyebrow, H1, filter/sort chips). | `templates/blog/src/components/PageHeader.astro`, `PageToolbar.astro` | `astro check` |
| 2a.3 | **`StoryGrid.astro` / `StoryCard.astro` / `StoryMeta.astro` / `Pagination.astro`** — the `story-grid` / `story-card` / `tiny-meta` / `pagination` vocabulary (the template's post-card is the seed). | `templates/blog/src/components/` | `astro check` |
| 2a.4 | **`CoverStory.astro`** (home band 1), **`WireBand.astro`** (home band 2 + `/news`), **`SectionFeed.astro`** (the `section-feed` shell). | `templates/blog/src/components/` | `astro check` |
| 2a.5 | **`LegalPage.astro`** (`legal-page`, `legal-updated`, `legal-body`, `legal-addresses`, `legal-emails`). | `templates/blog/src/components/` | `astro check` |

**2b. The designed home (§1.2)**

| # | Step | Files | Gate |
|---|---|---|---|
| 2.1 | **Add the `home` block to `SiteProfile`** (`lib/types.ts`): `{ layout, cover?, wire?, archive? }`, optional, byte-compatible when absent. | `lib/types.ts` | tsc |
| 2.2 | **Manifest**: emit `home` only when declared (like `sections`/`routes`). | `lib/scaffold.ts` | scaffold test |
| 2.3 | **Home variant** — a switch in `templates/blog/src/pages/index.astro`: when `manifest.home?.layout === 'nugl-wire'`, render the 3 bands (cover/wire from the feed seam, via `CoverStory` + `WireBand`; archive from `getCollection('posts')` at flat `postPath` via `StoryGrid`), else the current blog-style home. | `templates/blog/src/pages/index.astro`, `components/home/NuglWireHome.astro` | `astro check` |
| 2.4 | **Feed seam reuse** — the cover/wire read the existing feed render seam (`feed.render: 'ssr'` island/list); no new fetch path; the home renders with the feed down (empty state). | the feed files from 223 | feed e2e still green |
| 2.5 | **`bandParity: false`** on `sites/nugl.json` `design`, documented (eca precedent). | `sites/nugl.json` | verify bands → `skip` |
| 2.6 | **Fixture + e2e** — a new e2e leg `forge e2e — designed home`: a profile with `home.layout` + a feed renders `/` with the cover title + the archive post at its flat URL, and the feed-down case still renders the archive band. | `scripts/wp-fixture-server.mjs`, `tests/forge-e2e.test.ts` | e2e green |

> **Status (2026-12-22): 2b shipped.** The designed home is live in the
> template: `ForgeHome` type + `SiteProfile.home` + manifest `home` (emitted
> only when declared, byte-identical otherwise); `components/home/NuglWireHome.astro`
> composes the 3 bands — `CoverStory` (band 1) + `WireBand` (band 2, `#wire`) +
> `home-archive` heading + `StoryGrid` (band 3, latest 9 posts at flat
> `/<slug>/`, archive title from `home.archive.title`). `index.astro` switches on
> `manifest.home?.layout === 'nugl-wire'` (the blog-style home stays the
> fallback; a `frontPage` still wins). **Feed seam**: the home is prerendered
> static, so the cover/wire bands are SSR shells that fill from the SAME
> `/api/feed/<name>` route the `/news` island reads — `CoverStory` gained an
> optional `feed` prop + inline-fill script (first item), `WireBand` reuses the
> existing `FeedIsland`; one read path, the build never depends on a feed (the
> archive band renders with the feed down). `sites/nugl.json` carries the
> `home` block + `design.bandParity: false` (eca precedent). Verified: NUGL
> `astro check` 0 errors, build exit 0, `/` carries all 3 bands (9 story cards),
> `verify --feeds --minimal` → **`bands`/`band flow` skip**, `class coverage`
> 48/48, `feeds` pass (scorecard 12/16, 1 advisory = the pre-existing WP-source
> heading-order a11y). New tests: `scaffold.test.ts` "designed home" (3),
> `story-components.test.ts` (2), e2e leg "designed home" (1).

**2c. The page types (§1.3) — every type the design exposes**

| # | Step | Files | Gate |
|---|---|---|---|
| 2.7 | **`/latest`** — restyle `posts/index.astro` with `PageHeader` + `PageToolbar` + `StoryGrid` + `Pagination`. | `templates/blog/src/pages/posts/index.astro` | verify |
| 2.8 | **`/category/[...slug]/`** — nested category archive (27 categories incl. `business/industry`, `wellness/cooking`): `PageHeader` + `PageToolbar` + `StoryGrid` + `Pagination`; URL shape per the 223 §8b flat-route rule (the WP taxonomy slug path). | new `templates/blog/src/pages/category/[...slug].astro` | verify |
| 2.9 | **`/section/<topic>/`** — restyle the existing landing with `SectionFeed` + `PageHeader` + `StoryGrid` (already built at §8b.10, no new route). | `templates/blog/src/pages/section/[section].astro` | verify |
| 2.10 | **`/news`** — the SSR wire page via `NewsPage.astro` (feed list + read-at links). | `templates/blog/src/pages/feeds/[name].astro` (or the existing SSR feed route file) | verify |
| 2.11 | **`/tools/edible-dosage-calculator/`** — the `EdibleDosageCalculator` island (`client:load`), no build-time fetch. | new `templates/blog/src/pages/tools/edible-dosage-calculator.astro`, `components/EdibleDosageCalculator.astro` | `astro check` |
| 2.12 | **`/contributors/`** — author/contributor list from WP users (`Contributors.astro`); contributor detail route if authors are browsable. | new `templates/blog/src/pages/contributors/index.astro` (+ `[slug].astro` if needed) | verify |
| 2.13 | **`/shop`** — design landing (`ShopLanding.astro`) when no Woo source; product index when Woo exists. | new `templates/blog/src/pages/shop/index.astro` | verify |
| 2.14 | **Static pages** — About / About-our-publications / Contact / Advertise: page bodies from the `pages` collection via `PageDetail` (design chrome); `LegalPage` for terms/privacy/cookie. | existing `PageDetail.astro` + `[slug].astro` | verify |
| 2.15 | **Navigation + sitemap** — the masthead nav links every type; sitemap lists latest, sections, categories, news, tools, contributors, legal (the shop only when products exist). | `Masthead.astro`, `sitemap.xml.ts` | verify |
| 2.16 | **Rebuild NUGL** — scaffold + check + build against `staging.nugl.com`; confirm every §1.3 row renders at its URL with the design chrome. | — | build exit 0 |

> **Status (2026-12-22): 2b + 2c shipped.**
> Built + verified on NUGL: `/news`, `/shop`, `/tools/edible-dosage-calculator`,
> `/contributors` (the source blocks `_embedded.author`, so it renders the notice),
> `/posts/` + `/section/*` restyled, **`/category/<path>/`** (nested parent
> chain, subtree filter, `/page/N/` pagination — 27 archives; `business` = 10 pages
> matching the design's "109 stories · page 1 of 10"), and the **designed home**
> (2b — `nugl-wire`: cover + `#wire` + archive grid, `bandParity: false`).
> Remaining: Phase 5 bookkeeping (tick §8b.6, README, skill, temp cleanup).
> Phases 3 and 4 are done — deployed as run `51183629664`, smoke green.

### Phase 3 — profile + verification

| # | Step | Files | Gate |
|---|---|---|---|
| 3.1 | **Finalise `sites/nugl.json`**: posts + pages + `feeds: [wire]` + `design` + `design.bandParity: false` + `routes: {posts: flat, latest: true}` + `sections` (5) + `home` (layout + archive limit) + `deploy.publicOrigin` (see below). Tick §8b.6 "profile finalised". | `sites/nugl.json` | `forge forge --check` |
| 3.2 | **Re-run `forge verify sites/nugl.json --target … --feeds --minimal`**: expect `bands`/`band flow` = skip, everything else pass; record the scorecard in this doc. | — | 13/16 applicable, 3 skip |
| 3.3 | **Redirects**: confirm `redirects.json` is still correct after the home work (flat shape ⇒ 0 post rows; legacy slugs still one-hop). | `dist/client/redirects.json` | 0 chain, 0 missing |

**`deploy.publicOrigin` — decided: the Cloudways app host, not `https://nugl.com`.**

The profile's `publicOrigin` is what `ASTRO_SITE` bakes into every canonical, `og:url`,
sitemap and `forge-build`-adjacent link (Proposal 135: WordPress is never the public
origin; public is `ASTRO_SITE`). `nugl.com` is currently the live React SPA — the design
being replaced — and is still the destination, not the serving app. The **old** deploy
on this app baked the app host itself (its `/sitemap.xml` lists
`https://nodejs-1695560-6832307.cloudwaysnodeapps.com/…`). So the staging deploy keeps
`publicOrigin: https://nodejs-1695560-6832307.cloudwaysnodeapps.com`, matching what is
live. **The cutover to `https://nugl.com` is a one-line profile flip + re-dispatch**
(after DNS/Velocity domain routing is moved), not part of this deploy.

**Phase 3.2 scorecard (this run, staging + wire):**

```
✓ Language parity 80% · Token block · Class coverage 48/48 · Built ids ·
✓ Page structure 730 pages (0 defects) · Route keys 599 · Fact consumption ·
✓ Chrome facts · Inert declarations · Forms 1 · Feeds (0 fail, 0 warn)
– bands / band flow  (hand-designed front page, bandParity:false)
– font coverage / media budget  (media not localized in this temp build)
11/15 applicable passed (0 fail, 4 skip) — the 16-gate run after media
localization was 13/16 applicable, 3 skip.
```

**Phase 3.3 redirects (built dist):** `dist/client/redirects.json` = **1 row** —
`/posts/` → `/latest/` (301) — **0 post rows** (flat: source link is already
`/slug/`, so self-mapped rows are skipped) and no chains. Home canonical +
`og:url` baked to the app host; `#wire` present; `/latest/` + `/latest/page/N/`
emitted; a flat post (e.g. `/1-billion-reasons-why-more-states-will-legalize-recreational-pot/`)
emitted.

### Phase 4 — deploy + smoke

| # | Step | Command / artifact | Gate |
|---|---|---|---|
| 4.1 | **Rollback anchor recorded** — pre-deploy `site/nugl` commit `256464e27d74863caf7e1268b63aeabca32f79d6` (buildId `local-2026-12-14-gate-022`, old gated build). `forge lock` is the **handoff** lock (stops the forge overwriting a project for custom dev) — **not** a deploy lock; do **not** lock (a locked profile is skipped by the CI loop). Deploy safety = the anchor + the workflow gates (`verify`, boot gate, mirror-push). | `gh api repos/nvdigitalsolutions/nvoos-forge-sites/branches/site%2Fnugl` | anchor in this doc |
| 4.2 | **Deploy** — dispatch `.github/workflows/forge-sites.yml` (`workflow_dispatch`, `site=nugl`, `preview=false`, ref with the forge work). The self-hosted `forge-builder` runner must be **online** (was offline → job queued; started detached from `F:\GITHUB\actions-runner`). The workflow scaffolds, builds with `ASTRO_SITE=$publicOrigin`, runs `verify --minimal` (blocking, incl. feeds), the boot gate and force-pushes `site/nugl`. `gate.generated.json` is regenerated by the build as **`mode: "off"`** ⇒ ungated. | run `51183629664` | **success** |
| 4.3 | **Post-deploy smoke** (on `https://nodejs-1695560-6832307.cloudwaysnodeapps.com`, build marker `28f72e413e…-51183629664`): `/` 200 with `#wire` + archive, canonical → app host, page `robots` = `index, follow`; **`x-nvoos-gate` absent**; `/api/health` ok; `/api/feed/wire` **200**; `/latest/` `/section/grow/` `/shop/` `/news/` `/contributors/` `/category/business/` `/tools/edible-dosage-calculator/` all 200; flat posts 200; `/sitemap.xml` has `/latest/` + 45 `/latest/` entries; `/redirects.json` = the single `/posts/` → `/latest/` 301. | — | all green |
| 4.4 | **Rollback path recorded** — re-push the recorded `site/nugl` commit `256464e2…` (orphan branch: re-push that tree), or let Velocity keep the last-good release. | `gh api` / `mirror-push.mjs` | documented |

**Deploy incident — the image-fetch fix (Proposal 226.1, committed `28f72e413e`).**

Run `51179059087` failed at the last step of `astro build`: Astro's build-time
remote-image transform (`loadRemoteImage`) has **no timeout and no retry**, and
one transient `TypeError: fetch failed` for a staging image (twice in 2 runs)
aborted the whole 2,074-image build. Fix: `configureFetchRetry()` in
`lib/fetch-proxy.ts` (wraps `globalThis.fetch` for GET/HEAD with 4 bounded,
jittered retries on transient network errors; POST/other pass straight
through), called from `content.config.ts` beside `configureFetchProxy()`. +
4 unit tests (`tests/fetch-proxy.test.ts`, full suite 3025). The retry run
`51183629664` **succeeded** — the mirror branch moved `256464e2…` →
`7af10708e0fd439de9bf6882cd6800a75f96184e`.

**Note — `/posts/` on a managed runtime.** `routes.latest` removes the
`/posts/` index route and emits a `/posts/` → `/latest/` **301** row in
`redirects.json` (`_redirects`), which a **static** host honours. The managed
Node runtime does not consume `_redirects`, so `/posts/` currently 404s there
(pre-existing; not a regression from this work). Either add a managed
redirect route (serve `redirects.json` at request time) or accept the 404
until the cutover. Open follow-up.

### Phase 5 — bookkeeping

| # | Step | Files |
|---|---|---|
| 5.1 | Tick the remaining §8b.6 boxes (gate off, profile, corpus, standard gates, deploy). | `223-…-implementation-plan.md` |
| 5.2 | Update the proposals README 223/226 entries. | `docs/project/proposals/README.md` |
| 5.3 | Update the forge skill if a new seam was introduced (`home.layout`), and `templates/blog/README.md`. | `.agents/skills/mcp-ai-wpoos-astro-forge/SKILL.md`, `templates/blog/README.md` |
| 5.4 | Clean temp build dirs. | — |

---

## 4. Definition of done

- [ ] `x-nvoos-gate` absent from the target; app is public.
- [ ] `/` renders the `nugl.com` design: cover story (wire), live wire, "From the
      NUGL Archive" story grid — all at flat `/<slug>/` links.
- [ ] **every page type in §1.3 renders at its URL with the design chrome** —
      `/latest`, `/section/*`, `/category/*`, `/news`, `/shop`,
      `/tools/edible-dosage-calculator`, `/contributors`, the static/legal pages.
- [ ] the §1.4 components exist and are shared (no per-page duplicate chrome).
- [ ] `home` block on `sites/nugl.json`; `design.bandParity: false` documented.
- [ ] `forge verify --feeds --minimal`: 15/16 with `bands` **skip** (hand-designed
      front page), a11y advisory.
- [ ] `redirects.json`: 0 post rows (flat), legacy slugs one-hop.
- [ ] Deployed to the same Cloudways app; post-deploy smoke green; rollback named.
- [ ] Corpus decision recorded.
- [ ] §8b.6 ticked; README + skill updated; e2e `forge e2e — designed home` green.

> **Visual review follow-up (228).** Every deterministic gate above passes on the
> deployed build, but a Playwright + vision comparison against `nugl.com`
> (2026-12-23) shows the page still does **not** look like the design: the cover
> has no image/band (the headline overflows), the wire cards have no media, the
> design's shop / store / newsletter bands are absent, and motion is unreviewed.
> [Proposal 228](./228-forge-vision-uxui-motion-pipeline-proposal.md) turns that
> gap into a repeatable `forge review` (per-band × viewport capture → structural
> coverage → rubric VLM scoring → motion frames), with NUGL as the acceptance
> fixture.

> **Parity bands (228 follow-up, shipped).** The structural review's named gaps
> are closed on the designed home (commit `2c17ae36a6`):
> - `DailyEdit.astro` — the date-stamped daily-edit eyebrow row (band 0).
> - `CultureBand.astro` — "Beyond the headlines." culture feature + strip stories
>   (posts from the `culture` section category).
> - `ShopBand.astro` — "Wear what you're about." store rail (renders a note + link
>   to `/shop/` until a products collection exists).
> - `RecipesBand.astro` — "From the infused kitchen." recipe grid (posts from the
>   `cooking` section category).
> - `NewsletterBand.astro` — "The week's news, curated." digest island over the
>   wire feed (`data-digest-feed`).
>
> Render order: DailyEdit → CoverStory → WireBand → home-archive → CultureBand →
> ShopBand → RecipesBand → NewsletterBand. `sites/nugl.json` `review.bands` selects
> `.cover`, `#wire`, `.home-archive`, `.home-culture`, `.shop-band`, `.home-recipes`,
> `.newsletter-band`, `.site-footer`. Verified on a temp SSR build (730 pages):
> `forge review --no-capture` → "every expected band is present"; `verify --feeds
> --minimal` → language parity 80%, class coverage 80/80, page structure 730/730,
> feeds ✓; `tsc` clean; 3045 unit tests pass.

> **Managed redirect + masthead (shipped, commits `3d6426c6a5`, `d2fd7dbfea`).**
> - **`/posts/ → /latest/` on the managed tier.** The deployed app 404'd `/posts/`
>   even though `redirects.json` carried the row: a managed profile with no
>   `gatePublish`/`siteMcp` built the one-line server shim, which has **no redirect
>   stage**. Fixed at the root: every managed site now composes the front
>   controller (`gate → redirects → MCP → statics → Astro`); the gate no-ops when
>   its mode is `off` and the MCP stage skips when `deploy.mcp` is off. Verified by
>   booting a built NUGL target: `/` 200, `/posts/` → **301 `/latest/`**, `/latest/`
>   200. `verify-deploy-tree` now also requires `forge-gate/redirects.mjs`.
> - **Masthead tagline.** `chrome.tagline` = "Cannabis. Culture. What's next." in
>   `sites/nugl.json` (renders `.brand-tagline`, audited by `chrome-fact-audit`).
> - **Archive index link.** NuglWireHome's "All stories" links `/latest/` directly
>   when `routes.latest` is on (no 301 hop); "Explore culture" already targets
>   `/section/culture/`.
> - **Image optimization probe (commit `e7f7bb0377`).** A WordPress upload can
>   carry tens of KB of EXIF/XMP/IPTC before its JPEG SOF marker (dimensions); the
>   probe read only the first 64 KiB, parsed no dimensions, and `SmartImage` fell
>   back to a plain `<img>` (no `srcset`, no width/height). The probe now re-reads
>   once with a 1 MiB range when the SOF lies past the prefix. (The "broken
>   archive image" seen in a temp screenshot was a *static* server artifact: a
>   managed build proxies `/media/*` at runtime — the image returns 200 on the
>   deployed app.)
> Remaining: real product chips for the shop rail (needs a products collection on
> NUGL; staging has none), the vision-model rubric pass (needs a vision provider),
> and the composition `assets.dead-cms-path` errors (content-body images still on
> `/wp-content/…`, non-blocking).
>
> **Deployed (`forge-sites` run `51272915514`, build `0f48546a18`).** The parity
> build is live on the managed app: `/posts/` → **301 `/latest/`**, the masthead
> tagline renders, all bands (daily-edit, culture, shop, recipes, newsletter) are
> present, and the `boys-posing` image is now optimized to `/_astro/…webp`.
> A first dispatch (`51271370876`) failed at the flat-post preflight with a
> `TimeoutError`: `WpClient.fromProfile` ignored the profile's `fetch.timeoutMs`
> (45000) and used the 15s default, so one slow staging slug page aborted the
> deploy. Fixed in `0f48546a18` (fromProfile passes the timeout through), and the
> re-dispatch succeeded.
>
> **Band-by-band loop (commits `85d6d271f0`, `0d28f70ce4`; run `51281534989`).**
> nugl.com is a React SPA, so raw HTML shows only the cover/wire/archive shell —
> the comparison must be hydrated. `scripts/band-compare.mjs` renders both pages
> and lists every `<section>` (class, heading, eyebrow, height) after hydration.
> Gaps closed:
> - **Header ink**: was lime `#c2ff36` on a transparent/light header (unreadable);
>   set to the design's dark `#171916` (headerInk/navInk), `headerTransparent`,
>   nav weight 700 / no uppercase / normal tracking.
> - **Hero**: the cover is an image-backed hero (the first wire item with an
>   `image_url`, pill eyebrow, description, relative time, `Read at <publisher> ↗`),
>   beside an **`aside.wire-panel` "On our radar."** sidebar (`WirePanel.astro`:
>   NUGL.ai status, heading, deck, headline list with thumbnails). Wrapped in a
>   `hero-layout` grid (1fr + 302px).
> - **Wire band**: "Powered by NUGL.ai" eyebrow, subtitle, "Explore NUGL.ai"
>   link, topic filter pills (client filters feed cards by category).
> - **Archive band**: eyebrow "Original NUGL stories · Dates as first published",
>   title period, category filter pills, "Explore the NUGL Archive" link.
> - **Culture**: side strips capped at 3 (the design shows 3).
> - **Newsletter**: capitalised digest topics + relative time; two-line title.
> Known remaining differences: the culture feature uses the post title (the design
> has a curated 3-line headline); the shop band has no product rail (no products
> collection on NUGL staging); band heights differ slightly.

---

## 5. Risks

| Risk | Fires when | Mitigation |
|---|---|---|
| The designed home renders the feed in the build | the home imports the feed route instead of the seam | the home reads the **feed seam** (SSR page/island), never a build-time fetch; a feed-down build still renders the archive band |
| The home brings back the outline-band gate | `bandParity` left default (`true`) | set `design.bandParity: false` with the eca-precedent comment; verify it records `skip` |
| A designed home breaks existing profiles | the switch is unconditional | the switch is keyed on `manifest.home?.layout`; absent ⇒ unchanged blog-style home (byte-identical) |
| Deploy overwrites the live app | re-scaffold without a lock | the rollback anchor (`site/nugl` `256464e2…`) + the workflow gates (`verify`, boot gate, mirror-push) — `forge lock` is the **handoff** lock, NOT a deploy lock (locking would skip the CI loop) |
| Converting against the holding page | gate still on | Phase 0.1 is first; never measure against `coming-soon` |
| The wire leaks into the sitemap/search | the home links feed URLs | feed is never a collection (223 §1 rule 6); the home links only `/` + post paths + publisher links |

---

## 6. References (industry standards used)

- **URL / redirect strategy** — prefer canonical URLs + 301 for genuine moves;
  only 301 what actually changed; keep one hop; update internal links, canonicals,
  sitemap and structured data to the new URL form (Moz / Americaneagle / ZAG).
  → drives the flat-route decision (already shipped) and the 0-row redirect map.
- **Islands architecture** — static/prerendered by default, hydrate only the
  interactive islands (`client:*`), keep the wire an island over the runtime
  route (Astro docs "Islands architecture"; thatdevpro Astro SEO 2026).
  → drives the home: static bands + one feed island.
- **Launch checklist** — gate off before measurement, redirect map prepared
  before launch, rollback (previous artifact) named, smoke after deploy
  (Box UK / Grover / BrightCode). → drives Phases 0 and 4.
