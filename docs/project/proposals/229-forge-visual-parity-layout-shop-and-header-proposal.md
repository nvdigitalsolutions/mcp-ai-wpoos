# Proposal 229 — Forge visual-parity closure: layout system, shop rail (Shopify), header template, missing components

- **Status:** implemented (2026-12-23) — layout system, header template, shop rail + products source, news topic filter
- **Date:** 2026-12-23
- **Branch:** `feat/shedcloud-client-tier`
- **Depends on:** 226 (NUGL design conversion), 227 (parity close-out), 228 (vision review)
- **Acceptance fixture:** NUGL (`sites/nugl.json`) — design at `https://nugl.com/` (a React SPA), forged site at the managed app

## 1. Why

The 2026-12-23 hydrated band-by-band comparison (design vs forged home) closed the
*content* gaps (header ink, cover hero, wire band chrome, archive filters, culture
strips, newsletter copy) but left **three structural classes of drift**:

1. **Layout system** — the forge renders every home band boxed at one measure; the
   design mixes boxed and **full-bleed** bands with a wider container.
2. **Missing components** — the design has a hero sidebar (`aside.wire-panel`), a
   **product rail / "hanger" carousel** fed by the Shopify store, a richer
   masthead/actions row, and page-level components (story card actions, quick view,
   search/saved/cart affordances) absent from the forge.
3. **External data** — the shop band reads products from **`shop.nugl.com`** (a
   Shopify storefront), which the forge has no integration for.

## 2. Industry research (standards used)

| Area | Standard / finding | Source |
|---|---|---|
| Carousel accessibility | WAI-ARIA APG **Carousel pattern**: rotation control with an accessible name, auto-rotation stops on hover/focus and never restarts unless asked; `aria-live` used for **manual** changes only (never during auto-rotation) | W3C WAI APG carousel pattern |
| Carousel UX | CSS **scroll-snap** (`overflow-x:auto`, `scroll-snap-type: x mandatory`, `scroll-snap-align`) for product rows; `scroll-snap-stop: always` stops fast flicks skipping items; native scroll buttons via `scrollBy`; snap generally a win for horizontal card rows | Insiteful (Shopify CSS carousels), scroll-snap 2026, MDN |
| Shopify integration | Every Shopify storefront exposes **`/products.json`** (public, no key, `?limit=` up to 250, `?page=`, hard cap ~25,000 offset). The Storefront API (GraphQL) is the official path (public token) for richer data; `/products.json` is the sanctioned public feed | Shopify Storefront API docs, products.json limit write-ups |
| Headless checkout | Keep **checkout on Shopify**: link "Buy" to the product URL or use a cart permalink; the Storefront access token is public-safe (read + cart) | Shopify Storefront API, headless guides |
| Astro remote images | **Allowlist the CDN host** in `image.domains` / `remotePatterns`; images on non-allowlisted hosts fall back to a plain `<img>` | Astro Images docs, remote image allowlist guide |
| Boxed vs full-width | A **max-width container** (1200–1280px) for readability with **full-bleed** bands for impact; product grids use the container width, product text 600–800px; use `grid-template-columns: minmax()` for fluid layouts | LADS layout width, MDN responsive design, iShadeed |
| Full-bleed technique | A full-bleed band is a full-width element whose inner content is re-constrained (`.wrap { max-width: 1320px; margin-inline: auto }`) | MDN responsive design |

## 3. Gaps (measured 2026-12-23, viewport 1440)

### 3.1 Layout system — boxed vs full-bleed

| Band | Design width | Design bg | Forge width | Forge bg |
|---|---|---|---|---|
| hero (`hero-layout`) | 1320 (cover 990 + panel 302) | — | 1136 (cover 818 + 302) | — |
| wire (`#wire`) | **1440 full-bleed**, inner 1320 | `#171916` dark | 1136 boxed | transparent |
| archive (`home-edit`) | 1320 boxed | transparent | 1136 boxed | transparent |
| culture | 1320 boxed | transparent | 1136 boxed | transparent |
| shop (`home-shop`) | **1440 full-bleed**, inner 1320 | radial gradient | 1136 boxed | transparent |
| recipes | 1320 boxed | transparent | 1136 boxed | transparent |
| newsletter | 1320 boxed | `#c2ff36` | 1136 boxed | `#c2ff36` |

**Gap A — container measure:** 1136 vs 1320 (the forge `--forge-measure` is 75rem = 1200
with padding; the design's `.wrap` is 1320).

**Gap B — full-bleed bands:** the design's wire and shop bands are full-bleed
(1440) with their own background, and the inner content is boxed at 1320. The forge
has no full-bleed band concept; every band is boxed.

**Gap C — band backgrounds:** wire = dark `#171916`; shop = radial gradient. The
forge has neither.

### 3.2 Header template (masthead)

Design's `header.masthead` (rendered, hydrated):

```
header.masthead.wrap
├ a.brand  "NUGL" + span.brand-mark "®"
├ div.masthead-tagline  "Cannabis. Culture.<br><strong>What's next.</strong>"
└ div.masthead-actions
   ├ button.icon-button (search)
   ├ button.outline-button (Saved + bookmark icon)
   ├ button.icon-button.cart-button (cart)
   └ button.black-button "The NUGL Brief +"
```

plus a **two-row nav** below: `.primary-nav` (The Edit, All news, Markets, Cannabis,
Digital assets, AI & tech, Psychedelics, Business, Culture, Wellness, Grow, Recipes,
The Shop).

Forge header (current): `brand` (no ®), single-line tagline, 8-link nav, no actions.

**Gap D — masthead actions row** (search / Saved / cart / The NUGL Brief).
**Gap E — brand mark ® + two-line tagline** (Cannabis. Culture. / **What's next.**).
**Gap F — nav**: design has 14 links incl. the `/news?topic=…` topic filters.

### 3.3 Shop rail + Shopify (the "hanger" carousel)

Design's `section.shop-section.rail-section[data-testid=home-shop]`:

```
.wrap.rail-heading
  span.eyebrow "The NUGL store" · span.rail-divider · h2 "Wear what you're about."
.shop-rail
  .rail-filters
    button.rail-chip.new-chip "New" + count
    .rail-chip-row[role=radiogroup "Collection"] All / Kaya / Skillibeng / Tyson 2.0 / NUGL (+ counts)
    .rail-chip-row[role=radiogroup "Type"] All / Tees / Hoodies / Hats (+ counts)
    span.rail-count "137 pieces"
  .rail-stage
    span.rail-bar
    button.rail-arrow.prev / .next
    .rail-track[role=region][aria-label="… arrow keys to browse"]
      button.rail-item[aria-label="Name, $45.00. Open quick view"]
        .garment
          svg.garment-ph (hanger silhouette)
          span.garment-wire
          span.swing-tag (svg.swing-string + span.swing-card: strong.swing-now price)
          img[src=cdn.shopify.com/…?width=420]
```

Data source: **`https://shop.nugl.com/products.json`** (public; fields: `id, title,
handle, body_html, vendor, product_type, tags, variants[price, compare_at_price,
available, sku], images[src], options`). Collection/type counts derive from
`product_type` / `tags` / vendor or via `collections.json`.

**Gap G — shop rail component** (hanger styling, swing tags, filter chips + counts,
rail-count, prev/next arrows, arrow-key browsing, quick view).
**Gap H — Shopify data source** (no integration; NUGL staging has no `products`
collection).
**Gap I — Shopify CDN image allowlist** (`cdn.shopify.com` must be an authorized
Astro image host).

### 3.4 Other missing components (design pages, beyond the home)

Spotted across the design (home + section + story pages):

- **Story card actions**: bookmark button ("Save story", `aria-pressed`), image label
  chip ("Ganja Eats" play label), reading-time/eye count.
- **Search** overlay (masthead search button) + **Saved** panel (outline button).
- **Cart** + **quick view** (rail item opens quick view).
- **Shop page** (`/shop`) with collection/type filters and the rail.
- **Topic-filtered news** (`/news?topic=…`).

## 4. Approach

### 4.1 Layout system (Gaps A–C)

Introduce a **band-width contract** on the home (and template) rather than ad-hoc
widths:

- Widen the container measure for the designed-home layout to **1320px**
  (`--forge-measure: 82.5rem`) — via a profile token override, not a template-wide
  change (other sites keep 1200).
- Add a **band modifier** `.band--full` / `.band--boxed`:
  - `.band--full` → full-bleed (`width: 100vw; margin-inline: calc(50% - 50vw)`)
    with a viewport-wide background; inner content constrained by `.band__inner`
    (`max-width: var(--forge-measure); margin-inline: auto`).
  - `.band--boxed` → stays in the measure.
- Give the wire band and shop band `band--full` + their design backgrounds
  (wire `#171916` dark + light ink; shop radial gradient).
- Keep boxed bands as they are (they inherit the widened measure).

### 4.2 Header template (Gaps D–F)

- **Brand mark**: add optional `chrome.brandMark` (`"®"`) rendered in a
  `span.brand-mark` after the brand text.
- **Two-line tagline**: allow `chrome.tagline` to carry a newline (already typed for
  the topbar "embedded newline is the source's own `<br>`"); render `Cannabis.
  Culture.<br><strong>What's next.</strong>` — model as `tagline` + `taglineEm`
  (the emphasised second line).
- **Masthead actions**: use the existing `chrome.headerActions` (already typed) to
  render search / Saved / cart / "The NUGL Brief" buttons; add a `black-button`
  variant. Actions that need JS (search/saved/cart) render as buttons; the design's
  behaviour is an enhancement (a panel) — ship the buttons + a minimal accessible
  dialog.
- **Nav topic links**: add the `/news?topic=…` links (the `/news` page already reads
  the wire; topic filtering is a client filter on `?topic=`).

### 4.3 Shop rail + Shopify (Gaps G–I)

- **Shopify adapter**: a build-time fetch of `https://shop.nugl.com/products.json`
  (paginated `?limit=250&page=n`) → a `products` collection (or a `shop` block on
  the profile) with `id, title, handle, price, compareAt, available, type, tags,
  vendor, images[]`. Keep a **snapshot** fallback (the existing media/content
  snapshot pattern) so a Shopify outage degrades to the last committed catalogue.
- **Image allowlist**: add `cdn.shopify.com` to the profile's `imageHosts`
  (bake into `astro.config.mjs` image domains via the manifest).
- **Rail component**: `ShopRail.astro` — semantic: `<section>` + `.rail-filters`
  (radiogroup chips with counts), `.rail-stage` (prev/next buttons + `.rail-track`
  with `role=region`, `aria-label`, arrow-key + scroll-snap, `tabindex=0`),
  `.rail-item` buttons (aria-label "Name, $price. Open quick view") with the
  hanger/swing-tag styling and a `img` (Shopify CDN).
- **Accessibility** (APG): no auto-rotation; `aria-pressed`/`aria-checked` on chips;
  prev/next have `aria-label`; keyboard left/right; focus-visible ring; the track
  is a `role=region` with a label and `aria-live` only for manual changes.
- **Quick view**: a minimal `<dialog>` (product image, name, price, "View on
  shop.nugl.com" link) — checkout stays on Shopify.
- **Checkout**: link to the Shopify product URL (`https://shop.nugl.com/products/
  <handle>`) or use a cart permalink; never copy the cart into the forge.

### 4.4 Other missing components (incremental)

1. Story card: bookmark button (`aria-pressed`), image label chip.
2. Search overlay + Saved panel (masthead actions).
3. `/shop` page with the rail + filters.
4. `/news?topic=` filtered view.
5. Quick view dialog.

## 5. Acceptance

- **Layout**: the forged home at 1440 shows wire + shop bands full-bleed (1440) with
  inner 1320, boxed bands 1320, cover 990 + panel 302 in a 1320 hero-layout.
- **Header**: renders `NUGL®`, two-line tagline, the 4 actions, and the 14-link nav.
- **Shop rail**: renders the rail with chips+counts, rail-count, prev/next, hanger
  items from Shopify products (or the snapshot), keyboard + snap, quick view.
- **Gates**: `forge verify --minimal` (class coverage, page structure, feeds)
  passes; `forge review` structural bands all present; `forge compose` reports no
  new errors.
- **No regressions**: full unit suite green; other sites unchanged (the layout
  measure change is profile-scoped; the header additions are opt-in).

## 6. Risks

| Risk | Mitigation |
|---|---|
| Widen measure globally | profile-scoped token override; default stays 1200 |
| Full-bleed breaks a parent's measure | a band is a direct child of `main` (`main` must not constrain the band; inner `.band__inner` carries the measure) |
| Shopify outage at build | committed product snapshot + degrade to the last catalogue |
| CDN images blocked | allowlist `cdn.shopify.com`; non-allowlisted falls back to plain `<img>` |
| Carousel a11y | APG carousel pattern; no auto-rotate; keyboard + ARIA state |
| Shop data changes shape | adapter validates and ignores unknown fields; snapshot pins |

## 7. Order

1. Layout system (measure token + `.band--full` + wire/shop backgrounds).
2. Header (brand mark, two-line tagline, actions, topic nav).
3. Shopify adapter + product snapshot.
4. Shop rail component (hanger carousel) + quick view.
5. Story card actions, search/saved panels, `/shop`, `/news?topic=`.

## 8. Implementation record (2026-12-23)

### 8.1 Data source discovered — the design's normalized product feed

`shop.nugl.com/products.json` (Shopify) rate-limits a busy IP with HTTP 429
(`local_rate_limited`) and exposes only raw Shopify fields. The design itself
reads a **normalized product feed** at **`https://nugl.com/api/v1/products`**
(public, no key):

```json
{ "items": [ { "source_id", "handle", "title", "vendor", "product_type",
  "collection", "garment_type", "image", "url", "price_min", "price_max",
  "available", "is_new", "currency" } ],
  "total": 165, "page": 1, "page_size": 24, "has_more": true,
  "collections": [{ "name": "Kaya", "count": 135 }, …],
  "types": [{ "name": "Tees", "count": 101 }, …] }
```

`limit` is capped at **60** (422 above). It carries the collection/garment_type
facets and `is_new` the rail's chips and "New" chip need, and `url` points at
the Shopify product page (checkout stays on Shopify).

### 8.2 Shipped

| Area | What changed |
|---|---|
| **Layout system** | Profile token `tokens.measure: 82.5rem` (1320px). `.band--full` (full-bleed background) + `.band__inner` (re-constrained to the measure); `:has(> .band--full)` releases the `main` measure and re-constrains every boxed sibling. Wire band = `.band--full.band--wire` (`#171916`, light ink, lime active pill); shop band = `.band--full.band--shop` (radial gradient). |
| **Header** | `chrome.brandMark` (`®`), `chrome.taglineEm` (`<br><strong>What's next.</strong>`), `chrome.headerActions` now render as `<button data-action>` when they have no `href` (search / saved / cart / brief) with `header-cta--black` / `header-cta--outline` / `header-action--icon` skins; nav carries the `/news/?topic=…` links. Types + `chrome.generated.ts` interface + scaffold literal extended. |
| **Products source** | New `source: 'products-api'` collection (loader `loadProductsApiEntries`) reading `{items,total,has_more}`; mapping → the wc/v3 product entry shape (price, stock, images, categories = collection + garment_type, `shopUrl`, `vendor`, `isNew`). `cdn.shopify.com` added to `media.hosts`. A committed snapshot (`sites/<name>.products/<slug>.json` → `src/content/<slug>.snapshot.json`) is the fallback when the feed is unreachable (`--products-snapshot`). |
| **Shop rail** | `components/shop/ShopRail.astro` — the design's "hanger" rail: heading + `rail-divider`, `New` chip, collection/type `role=radiogroup` chips with counts, `rail-count`, rail bar, prev/next arrows, `role=region` track with scroll-snap + arrow-key scroll, `.rail-item` buttons (hanger silhouette, wire, swing-tag with price, Shopify CDN image), shared quick-view `<dialog>` whose "View on the store" is the Shopify product URL. APG carousel pattern: no auto-rotation. Home renders `ShopRail` when products exist, `ShopBand` note otherwise. |
| **News topic filter** | `/news/?topic=<topic>` filters `.feed-card[data-category]` client-side (MutationObserver re-applies after the feed island fills). |

### 8.3 Verified

- `forge verify --minimal` → **13/16 gates pass**, class coverage **152/152**
  (the 3 skipped are the hand-designed-front-page facts that do not apply).
- Hydrated home at 1440: header 1440, wire 1440 full-bleed, shop 1440
  full-bleed, rail item 178px, brand mark `®`, four header actions
  (`search/saved/cart/brief`).
- Shop rail renders 165 products with images, swing tags, chips + counts
  (New 51, Tees 101, Accessories 28, Hats 23, Hoodies 13), "165 pieces".
- Product detail route `/products/<id>/<slug>/` is on-demand (SSR) — the
  managed runtime serves it; the static prerender covers `/products/` only.

### 8.4 Not changed

- Story-card bookmark button, masthead search overlay / saved panel (the four
  masthead actions ship as buttons with `data-action`; their overlay panels are
  the next increment).
- `/shop` landing keeps its `ShopLanding` list; the rail is the home's band.

### 8.5 Second increment (2026-12-23)

| Area | What changed |
|---|---|
| **Masthead dialogs** | `components/HeaderDialogs.astro` — native `<dialog>`s for the four actions: Search ("Find your next read." + input + Pagefind results), Saved ("Your reading list." + localStorage list), Brief ("Meet the NUGL Brief." + newsletter form), Cart ("Your bag." empty state). The `[data-action]` buttons open them with `showModal()`; Escape/backdrop closes. |
| **Search** | `components/SearchIndex.astro` — lazy-loads the post-build Pagefind runtime (`/pagefind/pagefind.js`), debounced search rendering up to 10 results into the dialog. |
| **Saved / bookmarks** | `components/BookmarkButton.astro` (`aria-pressed`, localStorage `forge:saved`) on StoryCard (glyph) and the PostDetail header (`Save` outline). The Saved dialog lists the bookmarks; toggling reflects on every button. |
| **`/shop`** | now renders `ShopRail` (chips, counts, quick view) when products exist, `ShopLanding`'s coming-soon note otherwise. |
| **Gates** | `chrome-fact-audit` accepts `header-action` as the `headerActions` rendered marker; CSS for `header-action--saved`/`--brief` + bookmark + dialog styles. |

Verified: `forge verify --minimal` → **13/16**, class coverage 171/171, chrome
facts ✓; dialogs open (Playwright), bookmark toggles `aria-pressed`, search
returns Pagefind results; vitest 54 + 12 (chrome-fact-audit) pass.

### 8.6 Third increment — band rhythm, type scale, hero grid, rail focus (2026-12-23)

| Area | What changed |
|---|---|
| **Hero grid fix** | `.hero-layout` had the cover's inline hydration `<script>` as a grid child (a `<script>` with no computed `display:none` consumes a grid cell), so the cover stretched to 1125px and `.wire-panel` dropped to a second row at 0px width. The cover is now wrapped in `.hero-layout__cover` (script is out of the grid's flow) and the single-column base grid is explicit. Verified 990px cover + 302px panel, 28px gap — exactly the design. |
| **Type scale** | `sites/nugl.json` `tokens` pins the measured reading scale (`scale-body: 1rem`, `scale-h3: 1.25rem`, `scale-h2: 2.5rem`, `scale-h1: 3.25rem`, `scale-small: 0.75rem`) — the generated ladder was derived from px declarations only (`[6.5,7,7.5,13,28,49,83,125]`, so body read 13px against a real 16px and h2 49px against 38–42px). Explicit `profile.tokens` overrides always win (`mergeTokens`). |
| **Band rhythm** | The design's boxed bands use an asymmetric rhythm: `padding-top: 58px; padding-bottom: 7px`, a `26px` heading bottom margin, eyebrow `12px/800` `letter-spacing: .1em` with `12px` bottom margin, h2 `38px` at `line-height: 1` with `-0.065em` tracking. `.home-archive`, `.home-culture`, `.home-recipes` + `.section-heading` now match. |
| **Shop rail** | The band is now full-bleed: heading, filters and foot re-constrain with `.wrap`, the stage spans the viewport (`.rail-track` padded `calc(50% - 89px)` so the first/last piece can centre — the design's 600/600 at 1440). `<section>` padding `46/38`. Added the design's **coverflow focus** (`is-focus` scale 1.32, `is-near` 1.1; nearest item to the track centre, transform-only so snap geometry never reflows), and the **rail foot** — focused title + price, a progress bar (index/total), the type copy and `Shop the Collection`. The rail heading's h2 is the design's 11px uppercase caption. |

**Measured bands after this increment (1440, local build; feed bands need the
live runtime):** archive 1055 (design 1063), culture 643 (632), recipes 447
(463), shop **580 (= 580)**, cover 990×720 after the hero fix.

`forge verify --minimal` → **13/16** (3 skipped = hand-designed front page),
class coverage **187/187**, token block ✓, feeds ✓; design-language 76%
(threshold 0.6). Remaining §4 items: the rail's rail-progress bar is present
but non-interactive (drag/scrub) and the coverflow is discrete (focus/near)
not continuous; newsletter + wire heights are verified against the live
deployment since the static build has no feed.

### 8.7 Fourth increment — cover overlay, wire panel + wire band, newsletter (2026-12-23)

| Area | What changed |
|---|---|
| **Cover hero** | The cover's copy was in flow, so a long headline stretched the band (848px vs the design's 720). `.cover--has-image .cover__content` is now absolutely positioned bottom-left (32/30) with an `overflow: hidden` band; the 1400/1000 aspect ratio sets the height and the title is the design's 47.5px `clamp(2.25rem,3.3vw,2.97rem)` / 1.06 / −0.05em display face. **Live: 990×719 vs 990×720.** |
| **Wire panel (hero sidebar)** | The design's panel is 3 items in a 720px column: `padding: 22px 22px 19px`, 21px NUGL.ai wordmark, 25px `On our radar.` title (19/8 margins), 14px deck, 3 `wire-mini` rows at 14px vertical padding with 72px square thumbs, the `Updated …` note (11px/700), the third-party disclaimer (10px) and the `Load More` + `All news` bottom row. The script now defaults to **3** items and `Load More` reveals three more; `Updated …` uses the first item's relative time. |
| **Wire band** | Full-bleed `.live-section.band--wire` padding `43/47`, the feed grid's own margin zeroed, 24px band gap, and the **wire foot** — the freshness/attribution sentence plus `Open the full wire`. `Live wire foot ✓`. |
| **Newsletter** | Heading to the design's 46px display face (clamp max 2.875rem) at 1.02, column gap 50, `padding-block: 44px`, and the `What's inside the digest` sample button (56px, full-width outline). |

**Live bands after the cover + wire panel increment (1440):** cover **719**
(design 720), archive 1055 (1063), culture 643 (632), shop **580 (= 580)**,
recipes 447 (463). Wire and newsletter are feed-dependent; the wire band and
newsletter changes are in the next deploy. Remaining micro-diffs: archive card
copy is 14px shorter (story-card body order/eyebrow 13px vs 12px), newsletter
column ratio 1.1/1 vs the design's 619/563, culture/recipes ±16px.

`forge verify --minimal` → **13/16**, class coverage **194**, token block ✓,
feeds ✓; design-language 76% (threshold 0.6).

### 8.8 Fifth increment — wire band composition, card order, newsletter, gutter (2026-12-23)

| Area | What changed |
|---|---|
| **Wire cards** | The feed card now carries the design's order: a `tiny-meta` row (topic · relative time) **above** the 19px title, then the attached source link (publisher) below. `FeedIsland` emits the meta row + `.source-link`; `.live-section .feed-card` gets the design's 22/18 padding. |
| **Wire row composition** | The design's `.wire-band` / `.wire-col` rows are replicated client-side after the feed fills: **row 1** = a feature column (image card) beside two `.wire-col.is-stack` text columns; **row 2** = feature, stack, feature. Features are picked by `feed-card__media` presence, not feed order. This turns the previous 3-row flat grid (~953px) into the design's 2 rows. |
| **Band gutter** | At ≥84rem the band inner and `.wrap` drop their inline gutter (the design's `.wrap` at 1440 is 1320 wide, padding 0) — the 420px wire columns and 1256→1320 content depend on it. |
| **Newsletter** | 46px display heading (clamp 2.875rem / 1.02), 50px column gap, 44px padding, and the `What's inside the digest` sample button (56px). |
| **Wire foot** | The freshness/attribution sentence plus `Open the full wire`; the footnote is capped at 34rem so it wraps to the design's three-line block. |

**Live bands after this increment (1440):** cover ~707–736 (the aspect ratio
follows the live photo's source aspect; the box is always 990 wide),
**wire 1296** (design 1240; the grid 834 vs 830), archive 1055 (1063), culture
643 (632), **shop 580 (= 580)**, recipes 447 (463), newsletter 843 (796).
Remaining micro-diffs are content-length driven: the newsletter left column
is 41px taller (digest rows), archive card copy is 14px shorter, and the
wire band's 8 vs 9 cards (the feed returned 5 text items, so row 2 has no
second feature).

`forge verify --minimal` → **13/16** (3 skipped = hand-designed front page),
class coverage **194**, token block ✓, feeds ✓; design-language 76%
(threshold 0.6).

### 8.9 Sixth increment — the three-row masthead, card copy order, feed card labels (2026-12-23)

**The header was wrong, not just unfinished.** The generic template header is
a single row (brand + nav + actions). The NUGL design's header is a static
three-row block, and `chrome.headerTransparent: true` made that single row
`position: absolute` over the cover — the nav collapsed to 0px and the
masthead overlapped the hero. It was rebuilt as a real component.

| Area | What changed |
|---|---|
| **Masthead** | New `components/NuglMasthead.astro` — the design's anatomy: `<div class="utility">` (35px, `#171916`, 12px/700 +0.12em; "INDEPENDENT MINDS. EMERGING WORLDS." left, Investor relations · Kaya Herb House right), `<header class="masthead">` (157px, gap 34, 125px/1000 Arial wordmark with the 20px `®`, the 19px two-line tagline, and the four `data-action` buttons: search icon 42, Saved outline 44, bag icon 42, The NUGL Brief black 50) and `<div class="nav-shell">` (60px, `#fcfcf9`, 1px `#171916` bottom border; 14px/700 nav at 27px gap with the active 3px underline at `bottom: 9px`; News is a disclosure button with an All news + 5-topic panel; `NUGL.ai News wire ↗` at the right). |
| **Site-wide** | `Base.astro` renders the masthead instead of the generic topbar + `<header>` whenever `home.layout === 'nugl-wire'` (every page, not only `/`). The active nav item follows `Astro.url.pathname`. The dialogs are unchanged — `HeaderDialogs` still binds `[data-action]` by delegation. |
| **Chrome-fact markers** | The masthead carries the audit's markers: `brand-tagline` beside `masthead-tagline`, `site-nav` on the nav, `header-action` on the four buttons (the design classes still win by specificity). |
| **Utility links are data** | `chrome.utilityLinks` in `sites/nugl.json` drives the strip; `auditFeeds` gained `allowedLinkOrigins` (from those links) so the feed audit's upstream-origin leak check is not tripped by the brand's own Investor-relations link — a content link, not a feed read. |
| **Story cards** | `StoryCard` copy order is the design's: eyebrow (12px/800 uppercase) → title → excerpt (16px, 2-line clamp — the design's `-webkit-line-clamp: 2`) → `tiny-meta` (12px). The eyebrow was previously inside the meta row and the meta sat above the title. |
| **Feed cards** | The wire card's topic is the design's label (`market` → Markets, `ai` → AI & tech, `crypto` → Digital assets …) not the slug; the source link is real — the upstream's `publisher_name` is null, so the name is derived from the article host (known-host map: MarketWatch, Techmeme, Marijuana Moment, Psychedelic Alpha, CoinDesk, Cointelegraph, Reuters, Bloomberg, CNBC, FT; else a readable domain) and links to the article; `time` carries `datetime`. |
| **Wire composition (fix)** | The row composition required 2+ image features; when the feed's image allowlist left only one the band fell back to a flat grid and the lone image card ballooned the section to 2887px. It now fills rows of three columns (a feature owns a column, two text cards stack in one) so 1 feature + 8 texts → 2 rows. |
| **Panel minis** | The wire panel's mini items carry the design's square 72px thumb (`wire-thumb-square`) and a `datetime`. |

**Live bands after this increment (1440):** cover **707** (design 696–720),
**wire 1412** (1240–1264; rows 436/450 vs 403/427 — the 9 cards are taller
because the source link and the meta row are now real), archive **1085**
(1063), culture 643 (632), **shop 580 (= 580)**, recipes 471 (463),
newsletter 843 (777–796). Header measured: utility 35, masthead 157, nav
shell 59, brand 125px, gap 34, 13 nav links, active "The Edit".

`forge verify --minimal` → **13/16** (3 skipped = hand-designed front page),
class coverage **201/201**, chrome facts ✓, feeds ✓, token block ✓;
design-language 68% (threshold 0.6); feed-audit + feeds-route tests 55 pass.

### 8.10 Seventh increment — newsletter restyle, band gaps, /news, the section feed slice, shop grid (2026-12-24)

**Newsletter band.** The band's gutter had been zeroed by a `.band--full`
`:has()` rule; excluded `.newsletter-band` from it, so the band is 44px all
round. Eyebrow `#4f601c` (was lime-on-lime), the digest is the design's
outlined box (`#e4ff9e` bg, 1px `#9cc23a`, no radius, 16/18 padding), `li` a
`96px 1fr` grid (topic col 1, title + meta col 2), titles 14px/750, meta 11px,
the sample button a 56px outline `#627d22` with the envelope icon right, the
consent row spacing and the design's "hasn't launched yet" note copy.

**Band gaps restored.** From the design: wire `margin-top: 60px`, shop
`margin-top: 57px`, newsletter `margin-block: 51px 56px`. Live: 60 / 0 / 0 /
57 / 0 / 51.

**`/news/` rebuilt.** `NewsPage.astro` = `.wrap` page-header (eyebrow "A wider
perspective", 68px "The NUGL news wire.", lede, ink rule) + `WireBand` (extra
pills: World Front Pages, World Business; `live-state` "Connected") +
`NewsletterBand`. `news.astro` passes `showNewsletter` and `digestFeed`.

**`PageHeader` design styling** scoped to `body.site--designed-masthead` (Base
adds it when `home.layout === 'nugl-wire'`): padding 46/0/30, 1px `#171916`
bottom rule, h1 `clamp(2.5rem,4.7vw,4.25rem)` 700 / -0.07em, lede 650px muted.

**Section landing = a feed slice.** New `SectionWirePage.astro`: `.wrap`
PageHeader (eyebrow "The NUGL collection", the 68px title + period, lede) →
`.wrap.page-grid > section.section-feed` (`.section-feed-head` flex
space-between, 2px `#171916` bottom rule, eyebrow "Fresh from the industry",
count "N of M headlines") → `FeedIsland showSummary` (`.wire-grid-single`,
3-col gap 0/1.875rem) → `.section-feed-foot` (note + 46px "Load more"
`.outline-button`) → `NewsletterBand`. `[section].astro` branches on
`home.layout === 'nugl-wire'`; other profiles keep the posts archive.
`FeedIsland` gained `showSummary` (`.feed-summary` from `item.content`, 2-line
clamp), `heading`, and `wire-grid-single`; the wire feed's `fields` gained
`content` (the allowlist includes it).

**Shop grid.** New `ShopGridPage.astro` — the design's `/shop/`: header
(eyebrow "The NUGL store / All collections", h1 "Wear the culture.", lede),
`.shop-meta-row` (count + checked date, sort `<select>`), `.shop-chips`
(COLLECTION + TYPE radiogroups with counts) and a `.product-grid` (4 cols
312.75px, gap 35/23) of `.product-card` (`.product-photo` with
`.product-badge` + `.new-badge`, `.product-copy` title + `.price`,
`.product-type`). Client script filters by collection/type and sorts;
cards link to `shop.nugl.com/products/<handle>`. `shop.astro` branches on
`designed` → `ShopGridPage`, else `ShopRail`.

**Shop hanger cut-outs.** `ShopRail` marks a `.png` image `is-cutout` so the
design's `drop-shadow` reads (idle 14/14 @13%, near 20/18, focus 26/22 @20%);
non-cutout JPGs get a quiet tile (`object-fit: cover`, surface bg, no padding).

**A11y fixes.** The shop grid's `.product-copy h3` sat directly under the h1
(h1→h3 skip) — added a visually hidden `h2` ("All products") so the grid is
h1 → h2 → h3. The designed home had no page heading at all — a visually
hidden `h1` in `NuglWireHome`. `forge verify --minimal` → **13/16**; page
structure: 731 pages, no heading gaps, every image described; the only
advisories are the generic `/coming-soon/` + `/maintenance/` skip-link notes.

**Live check:** `/shop/` 200 — `shop-grid-page`, 319 `product-card`, "Wear the
culture.", "All products"; `/section/culture/` — `section-wire-page`,
`section-feed`, `feed-summary`, "Fresh from the industry", Load more.

### 8.11 Eighth increment — section pages read their own feed, the hanger rail, a CMS socket retry (2026-12-24)

**The section pages were empty.** The design's `/section/<x>/` reads a
**per-section feed**, `nugl.com/api/v1/section-feed?section=<slug>` — items
carry `summary` / `publisher` / `url` / `categories` / `label` / `section`
(and the section's own eyebrow: "Fresh from the industry", recipes
"Fresh from the kitchen"). The forge had wired the page to the **wire** feed
(`nugl.ai/api/news`, whose categories are `ai`/`crypto`/`market`) and then
filtered cards by `data-category === 'culture'` — which never matches, so
every section showed **0 of 15** cards. Fix: declare five feeds on the profile
(`section-business`, `section-culture`, `section-wellness`, `section-grow`,
`section-recipes`), point `SectionWirePage` at its own feed (no topic filter),
make `FeedIsland` tolerate both item shapes (`summary`/`publisher`/`url` as
well as `content`/`publisher_name`/`source_url`; `categories`/`label` as well
as `category`), and paginate the section feed 6 at a time with Load more and
the "N of M headlines" count. All five live: business 60, culture 27,
wellness 60, grow 16, recipes 34 items.

**The hanger rail.** `ShopRail` now shows **transparent PNGs only** (a JPG
studio shot cannot hang on a pole — it renders as a rectangle with a shadow
around the rectangle; the rail falls back to all products if a source has no
PNGs). Geometry follows the design: `.rail-item` 240px, scale 0.74 → 0.84
near → 1.22 focus, track padded half an item (120px) so the focused piece
centres; the pole is a 2px `linear-gradient(#9aa096,#6d7369)` wire from the
top with the design's hook curve (`:after`, bottom-right radius); the price
tag hangs from the pole centre (`left: calc(50% + 1px); top: 14px; rotate(-3deg)`
→ `rotate(5deg)` on hover) with the string (stroke `#b3a88f`) and the card
(`#fbf6ea → #f1e8d3`, Georgia, price 13px/700) below it — the price sits on
the tag.

**A dropped CMS socket no longer fails the build.** `WpClient.get()` had no
retry on a network error, so a single `ECONNRESET` on the WordPress REST
fetch killed the whole forge run (deploy `515205581`, 30 s in). It now
retries a non-abort network error 3× with backoff; an abort/timeout (the
profile's `WP_FETCH_TIMEOUT_MS` bound) is never retried, so the timeout test
stays green (18/18).

**Wire filter.** Works as designed (15 → 10 visible on `ai`). Clicking a topic
the live wire currently has no items for (`cannabis`, `psychedelics`)
hides every card — correct given the data, no message yet (follow-up: an
empty-filter note).

### 8.12 Ninth increment — the cover carousel, the topic pill, the image label, the tagline (2026-12-24)

**The cover is a five-slide carousel**, not a single hero. `CoverStory` now
renders the design's deck: `.cover-slides` (aria-live) of `.cover-slide`
(`is-active`, the rest `inert` + `aria-hidden`), each with `img.cover-image`
(+ `.cover-topic-image` for the `/topic-art/<topic>-2.webp` illustration),
`.cover-credit` ("Image: …" / "Illustration · NUGL topic art"), `.cover-top`
(eyebrow "On the wire · AI & tech"), `.cover-content` (`p.cover-long` /
`.cover-xlong` headline, the `.cover-description` publisher · time, the
`.cover-bottom` lime "Read at …" CTA and the `.cover-caption`), and the
`.cover-controls` (prev/next + `.cover-dots`). It rotates every ~7s and
pauses on hover/focus; the slide headline is a `<p>` (the page's single `<h1>`
stays the visually-hidden one from `NuglWireHome` — the slides had doubled it).
`templates/blog/public/topic-art/<topic>-2.webp` now resolved through
`sites/nugl.assets/topic-art/` + `profile.assets` (committed; live 200).

**The topic pill.** `.wire-mini-topic` was bare accent text; it is the
design's chip now: `#e2e7d6` background, 999px radius, `#171916` ink, 10px/800
uppercase, `padding: 1px 6px`.

**The image label.** `.image-label` moved to the image's top-left
(`top/left 12px`, paper `#fcfcf9`, 10px/800, `.07em`, uppercase) — the design's
placement, not the bottom-left dark chip.

**The daily-edit tagline** now sits at the far right (`margin-left: auto`),
the label + date leading.

**Class-coverage gate bug.** The built-HTML scan read `class="…"` inside
inline `<script>` bodies, so the island's template literals (`class="${cls}"`,
`'is-current'`, `===`) were reported as unstyled classes (12 inert). `classesByBand`
now strips `<script>` blocks first — 189/189 resolved, 13/16.

**Deploy note.** Three forge runs failed on transient upstream errors (a
`WpClient` ECONNRESET → fixed in §8.11, then a `localize-media` 20s image
timeout on the slow staging host, then a build fetch timeout). Each was retried;
the final run succeeded.

### 8.13 Tenth increment — the hero cover fixed, filter pills as the design, the NUGL footer (2026-12-24)

**The cover carousel collapsed to 0 height.** My §4.8 carousel made the slides
`position: absolute` inside `.cover-slides`, which was `position: relative;
inset: 0` with NO height — so the deck had no box and the hero showed nothing.
Fix: the `.cover--carousel` box is the positioned parent (`position: relative;
min-height: 560px; overflow: hidden`) and `.cover-slides` is
`position: absolute; inset: 0`. Also the radius: the design's `.cover` is
**square** (no border-radius) with `background: #173e2d` — the forge's 6px
radius on `.cover.cover-wire` / `.cover--carousel` was wrong, so both are now
`border-radius: 0`. Live: cover 819px tall, radius 0px, bg `rgb(23,62,45)`.

**Filter pills.** The design's pill is square-cornered (`border-radius: 0`),
`min-height: 36px`, `padding: 8px 14px`, `font-size: 12px`, `font-weight: 700`;
the active pill is the ink block (`#171916`/white) and on the dark wire band the
design overrides it to `border-color: #4b5146; color: #d0d7c6` with the active
lime `#c2ff36`/ink. The forge's were 999px rounded and 13px/600 — fixed.
And a pill whose topic currently has no headlines no longer empties the band:
a `wire-filter-empty` note ("No headlines in this topic right now." + a
Show all topics button) appears instead.

**The NUGL footer** (`NuglFooter.astro`) — the design's own footer, rendered
instead of the generic one for the designed home: `.wrap.footer-main` (4-col
grid `1.35fr 1fr 1fr 1fr`, 40px gap, ink top rule, 48/40 padding) with the
64px NUGL® logo + the two-line tagline and three link columns (Explore, The
NUGL world, Stay connected); `.wrap.footer-bottom` (line rule, 10px muted,
copyright · 18+/21+ note · legal links). Legal links use the live slugs
(`/terms-of-use/`, `/privacy-policy/`; `/cookie-policy/` renders 404 today).
Live: footer 340px, grid `372 276 276 276`.

**Proposal 230** (`docs/project/proposals/230-forge-systematic-recursive-parity-loop-proposal.md`)
records the next-phase plan: catalogue the missing fact families (padding,
gaps, overlays, radius, z-index) and run a recursive Measure→Diff→Triage→Apply→
Verify→Score loop with a math gate (SSIM per band + box delta + scale/radius
checks) and AI as triage only.

### 8.14 Eleventh increment — the home feature-strip band, and the band order (2026-12-24)

Enumerated the design's home component order from the bundle
(`daily-edit → hero-layout → feature-strip → live-section → edit (archive) →
culture → shop-rail → recipes → newsletter → footer`) and found one band the
forge did not have.

**The feature-strip** (`.feature-strip` / `.strip-story`) — three editorial
stories between the hero and the live wire: a 3-column grid
(`repeat(3, minmax(0,1fr))`, `padding-bottom 26px`, a hairline bottom rule), each
column a 92px thumb beside the eyebrow (the section, `#416b18`), the 16px
headline and the relative time; the middle column carries the right border,
the outer columns drop their padding. New `FeatureStrip.astro` (renders the
first three posts from the same collection the archive reads) + CSS;
wired into `NuglWireHome` between the hero and the wire band. Responsive:
2 columns ≤ 63.99rem (3rd hidden), stacked ≤ 39.99rem.

Live check: `feature-strip` present, band 148px, grid `440 440 440`,
padding-bottom 26, item grid `92px 1fr`, and the home band order now reads
`daily-edit → hero-layout → feature-strip → live-section → home-archive →
home-culture → shop-section → recipes → newsletter → footer` — the design's
own sequence. `forge verify --minimal` → **13/16**, class coverage 198/198.

### 8.15 Twelfth increment — the section page's own stories, and the feed images (2026-12-24)

The design's section page (`qi`) is **both** the feed slice and an archive: a
page-header, then the `section-feed` ("Fresh from the industry"), then a
`page-toolbar` ("N stories · dates shown as originally published" + a
Newest/Oldest sort) and a 3-column `story-grid` of the section's own posts,
with pagination, then the newsletter. The forge's `SectionWirePage` rendered
only the header + feed slice — the **internal stories never appeared**.

- **The section's own stories** now render below the feed: `SectionWirePage`
takes the section `posts` + `hrefFor` (from `[section].astro`), renders the
page-toolbar and a paginated `StoryGrid` (`section-stories`). The grid gets a
`label` so `StoryGrid` emits its `<h2>` (the cards' `h3` must not skip the h1).
- **The feed images** were blocked by an empty `imageHosts`: the section feeds
carry a few real images (business 10, wellness 1, recipes 6) on hosts the
profile did not allowlist. `sites/nugl.json` now lists them (business: 7
hosts incl. `jamaica-gleaner.com`, `ml.globenewswire.com`; wellness
`projectcbd.org`; recipes `cdn.shopify.com`).

Live: `/section/culture/` → `section-stories`, `page-toolbar`, `story-grid`,
96 `story-card`; `/section/business/` → 60 feed cards, **10 with images**,
12 story cards, toolbar "27 stories · dates shown as originally published".
`forge verify --minimal` → **13/16**, class coverage 198/198.

### 8.16 Thirteenth increment — the wire band ("The world, in motion.") measured against the design (2026-12-24)

A side-by-side Playwright probe of the design's `#wire` band and the forge's
found both type mismatches and a **structural** one.

**The structural bug: the band composition never ran.** The island composes a
band only when there is at least one image feature (`features >= 1 && texts >=
4`). The wire feed's image allowlist was stale (`images.mktw.net`,
`cdn.cointelegraph.com`, `images.coindesk.com`); the live feed's images now
come from `ichef.bbci.co.uk`, `www.jamaicaobserver.com` and
`s3-images.ctmedia.io`, so **every image was dropped** → 0 features → the cards
stayed in a flat list (section 2246px, no `.wire-band` / `.wire-col`).
Allowlisting the three hosts restored the 2-band × 3-column composition
(420px columns).

**Type/measurement fixes (design → forge):**

| Prop | Design | Was | Now |
|---|---|---|---|
| wire h2 size / line / tracking | 42 / 42 / −2.73px | 40 / 40 / −2.6px | 42 / 42 / −2.73px |
| subtitle size / colour / max-w | 16px / `#a9b09f` / 620px | 15px / rgba(255,255,255,.72) / 530px | 16 / `#a9b09f` / 620 |
| `.live-topline` margin-bottom | 24px | 0 | 24px |
| `.live-state` (Connected) | `.feed-state` 10px/800 `.07em` `#c5cfb9`, dot `#538600` + `#c2ff36` ring | 12px/700, white-72% | design values |
| card title tracking | −0.665px (−.035em) | normal | −0.665px |
| band row gap | none (one grid row) | 30px | `column-gap` only |
| stacked column | two equal cards (`flex: 1 1`) | `space-between` gap | `flex: 1 1`, columns stretch |

Live after: section 1468 (was 2246), band 1 **412** (design 403, ~2%), the
stacked text cards even (194/194 in band 1). Remaining: band 2 499 vs 427 —
its text stack stretches to the feature height (the design's text card is
201px; ours 194–237 depending on a 3-line title) — a content-driven 60px, the
same class as the earlier "wire band ~12% over" note. `forge verify --minimal`
→ **13/16**, class coverage 198/198.

### 8.17 Fourteenth increment — the /news page measured against the design (2026-12-24)

The design's `/news` (`Ji`) is a page header + the **same wire band in full
mode** (`Ca full`) + the newsletter. The band in full mode caps at **12 items**
(`d = 12`) and renders the composed bands (3 × 403 in the design). Measured
differences and fixes:

| Property | Design | Was | Now |
|---|---|---|---|
| wire cards | 12 | 23 | **12** (`NewsPage` default `maxItems = 12`; the feed's 120 was passed through) |
| bands | 3 | 5 | 3 |
| band columns | 420px ×3 (1320) | 398.6px ×3 (1256) | **420px ×3** |
| pill font | 14px | 12px | 14px |
| pill height | 37 | 36 | 36 (1px border) |
| h1 | 68px | 67.68 | ✓ |

**The 1256 width had two causes:** (1) a full-bleed band's `.band__inner`
kept its `clamp()` padding at ≥84rem (the `.wrap` drops it) — the padding rule
now follows the measure at the wide breakpoint; (2) the `/news` wire band is
**nested** inside `article.news-page`, so `.site-main:has( > .band--full )`
never matched and the main kept its 2rem padding + 1320 max-width. The
`:has( .news-page .band--full )` rule now releases the main and re-constrains
the news-page wrap and newsletter to the 1320 measure.

Live after: band 1320 with three 420px columns, heights 425 / 425 / 436 (design
403 ×3 — content-driven), 12 cards, 8 pills at 14px, newsletter 1320.
`forge verify --minimal` → **13/16**, class coverage 198/198.

### 8.18 Fifteenth increment — the static/legal pages: real copy, and the `override` fix (2026-12-24)

The static copy pages (`/about/`, `/contact/`, `/privacy-policy/`,
`/terms-of-use/`, `/advertise/`) rendered **empty bodies** on the forge. The
cause is structural: the staging WordPress pages for those slugs exist but carry
**no `content`** (`about` `<p></p>`, `terms-of-use` / `privacy-policy` /
`advertise` / `contact` empty) — the copy lives in the design's SPA bundle and
its `/api/v1/legal/<slug>` endpoint, not in the CMS. So a build that reads only
the CMS has nothing to render.

**Where the real copy is:** `https://nugl.com/api/v1/legal/<slug>` returns
`{ path, title, description, last_updated, body_html }` for `terms`
(design's `/terms` → the forge's `/terms-of-use` slug), `privacy-policy` and
`cookie-policy`; the SSR'd `/about/` and `/contact/` carry their body in the
`static-body` div. The **hybrid-local** seam (`sites/nugl.content/`) already
exists for this kind of gap-fill.

**The seed (`sites/nugl.content/pages/`, 5 `.mdx` + `.html` pairs):**

| Slug | Source | WP id | Note |
|---|---|---|---|
| `about` | design SSR `static-body` | 21280 | `override: true` |
| `contact` | design SSR `static-body` | 73 | `override: true` |
| `privacy-policy` | `/api/v1/legal/privacy-policy` | 21274 | `override: true`; `modified` = design's `last_updated` (2026-12-18) |
| `terms-of-use` | `/api/v1/legal/terms` | 21276 | `override: true`; `modified` 2026-12-19 |
| `cookie-policy` | `/api/v1/legal/cookie-policy` | — | **new route** (design's footer links to it; the forge served 404) |

The profile gains `content: { snapshot: true }` so `resolveContentDir` copies
`sites/nugl.content/` into `src/content/` (the scaffold **refuses** a snapshot
profile it cannot find — the safety net is never silently absent).

**Two real bugs surfaced by the override path — both fixed in `lib/wp-loader.ts`:**

1. **`override` never survived the content schema.** `contentSchemaFor` declares
   `override: z.boolean().optional()` but its `.transform()` built an explicit
   object literal that **omitted `override`** — so `entry.data.override` was
   always `undefined` and every override fell back to "WordPress wins". Fixed
   by carrying `override: raw.override` through the projection (with a
   regression test that parses through `contentSchema`).
2. **The override branch skipped the a11y normalisation.** The normal `adoptLocal`
   path passed `a11y` to `localStoreEntry`; the override branch did not — so
   the override body's `h3`-first outline (the design's own, under the page
   `<h1>`) tripped the heading-order gate on `/contact/`. The override branch
   now passes `a11y` too; `headingLevels` shifts the body uniformly (contact's
   `h3` → `h2`).

**Build evidence:** the loader logs `pages: local "about.mdx" overrides
WordPress "about" (id 21280)` for all four overrides; `/about/` body 3036 chars,
`/contact/` 552, `/privacy-policy/` 6919, `/terms-of-use/` 6035,
`/cookie-policy/` 1791 (new). `forge verify --minimal` → **13/16** (3 skipped =
hand-designed front page), class coverage 198/198, page structure clean.

**Still open for these pages:** `/advertise/` is SPA-rendered (a `page-grid` +
`format-grid` cards from the bundle's `fs` map + `enquiry-panel` form) and its
classes (`advertise-layout`, `format-grid`, `format-card`, `enquiry-panel`) do
not exist in the forge CSS yet — so it is intentionally not seeded here; it
needs the matching component + CSS before the copy lands.

### 8.19 Sixteenth increment — the filters (wire topics, home archive, section sort) (2026-12-24)

Three separate filters were inert or dropped content. The fixes follow the
design's own semantics, read out of its SPA bundle.

**What the design does (measured from `main.a400f807.js`):**

- The wire band's topics are `["all","market","cannabis","crypto","ai",
  "psychedelics","frontpages","business"]`, the last two labelled "World Front
  Pages" / "World Business". It **filters the whole feed first, then slices**:
  `k = "all"===c ? … : items.filter(e => e.category === c); N = k.slice(0, 12)`.
- The home archive's pills are `["All stories","Business","Culture","Wellness","Grow"]`
  and selecting one **swaps in that section's own list** (`edit_filters[name]`,
  6 each, served by `/api/v1/edition`) — it does not hide cards.
- The world pills are a **different source**: `/api/v1/front-pages?scope=world|business`
  (a `frontpages` viewer with `publication`/`country`/`detail_url`, `fp-*`/`fpv-*`
  classes), not the wire feed.

**Bugs and fixes:**

| Filter | Was | Now |
|---|---|---|
| Wire topic pills (`/` + `/news/`) | hid by `data-category` among the already-sliced 12 → `cannabis`/`psychedelics` read 0, `world-*` had no data | `FeedIsland` keeps the **whole list** and exposes `__feedAll` / `__feedRender`; the pill filters the full feed then slices + re-composes (design order) |
| `?topic=` deep link (`/news/`) | same slice-only hide | uses the same full-list re-render hook |
| Home archive pills | hid among 6 posts → `culture`/`grow` read 0 | one hidden `StoryGrid` **per section** (category-matched, 6 each), swapped on pill click (the design's `edit_filters`); new `.home-archive__panel` style |
| Section page **Newest/Oldest** sort | `<select data-section-sort>` had **no handler** | `StoryCard` emits `data-date`; the sort reorders the grid's cards client-side |
| World pills (`world-front`, `world-business`) | wrong values, no data | removed from `/news/` — every visible pill now works (the front-pages viewer is a separate feature, below) |

**Verified in a local build (Playwright against `dist/client`):** `/news/`
cannabis **1**, crypto 3, psychedelics 1, ai 12, market 9; home archive
business/culture/wellness/grow each **6 cards**; the home wire band cannabis 1;
section sort `oldest` flips the date order (2023-03-10 → 2021-08-06).
`forge verify --minimal` → **13/16**, class coverage 199/199, page structure
clean.

**Follow-up (recorded, not built): the front-pages world viewer.** The design's
`/news` swaps the wire band for a `frontpages` panel (`fp-card` / `fp-search` /
`fpv-*`) fed by `/api/v1/front-pages?scope=world|business` (items:
`{publication,country,image_url,detail_url,freshness}` — a different card shape
than the wire list). It needs its own feed route + card + CSS before the two
world pills can return.

### 8.20 Seventeenth increment — the shop facets + filters (2026-12-24)

Measuring the design's `/shop/` against the forge found the **Collection chip
row empty** and the card badge gone.

**What the design does (from the bundle):** the `/shop/` page filters and sorts
**server-side** through `/products?collection=&type=&sort=&page=&limit=24`,
reading the API's own facet arrays — `collections: [{name,count}]`
(`Kaya 129`, `Skillibeng 14`, `Tyson 2.0 2`, `NUGL 14`) and `types`
(`Tees 96`, `Hoodies 13`, `Hats 24`, `Accessories 26`) — with four sorts
(`featured`, `price_asc`, `price_desc`, `title`).

**The bug:** the products-api row sets `categories: [collection, garment_type]`
as **plain label strings**, but `extractRaw`'s `wcCategories` only accepted
`{ name }` objects (the wc/v3 shape) and its fallback `extractCategorySlugs`
needs `_embedded['wp:term']` — neither matched, so every product's `categories`
was `undefined`. The collection chips tallied `tags` (now empty), the badge
never rendered, and `data-search` held only the garment type.

**Fixes:**
- `extractRaw` accepts a plain string category too (keeps `{ name }` objects).
- The products-api mapping carries the API's **`collection`** as its own field
  (schema + transform + `extractRaw` + the loader row), so the Collection facet
  no longer mixes in garment types (`tees`/`hats` were showing as collections).
- `ShopGridPage` and `ShopRail` derive the Collection facet from `collection`,
  the Type facet from `type`, include the collection in `data-search`, and the
  card badge reads `collection` first.
- `ShopGridPage` gains the design's fourth sort option **Name: A–Z**.

**Verified in a local build (Playwright):** the chips now match the design
exactly — collections Kaya 129 / NUGL 14 / Skillibeng 14 / Tyson 2.0 2, types
Tees 96 / Hoodies 13 / Hats 24 / Accessories 26; the badge shows "Kaya
collection"; the title sort orders A–Z. `forge verify --minimal` → **13/16**,
class coverage 199/199. New `extractRaw` regression tests (55 in wp-loader).

**Follow-up (not built):** the design paginates the shop (24/page, server-side);
the forge renders all 159 products in one page and filters/sorts client-side.

### 8.21 Eighteenth increment — filtered/section feeds keep the composed band layout (2026-12-24)

The user reported the **filtered** wire lists dropping to a flat list while "All
topics" kept the composed bands; measuring confirmed it and it had one root
cause plus one more instance.

**The design's composition (from its bundle, `Sa()` / `pi()` / `Na()`):**

- `Sa(items, hasImg, cols)` always composes **bands** — walking the items six
  at a time, choosing each band's kind from the window (`img` all thumbs,
  `text` none, `mixed` some), one item per column for img/text, image-then-
  paired-text for mixed. Every band is `.wire-band` with `--cols` (3/2/1 at
  the design's 900px/680px breaks).
- A section feed adds `pi(items, leadCount, hasImg, cols)`: the first
  `leadCount` items form a **lead band** (one per column), the rest `Sa()`.
- So the design NEVER falls back to a flat list — an all-text filtered list is
  `wire-band-text` bands, still a 3-column band.

**Bugs:**
- The forge's `compose()` required `features >= 1 && texts >= 4`. A filter that
  left no image items (the AI, Cannabis topics) skipped composition → 0
  `.wire-band`, flat flex list (measured: `bands: 0, gridDisplay: flex`).
- The section feed (`.section-wire-page`) was a flat `wire-grid-single` list —
  the design composes it too, with a per-section `lead_count`
  (business 4, wellness 4, grow 2, culture 0, recipes 0).

**Fixes:**
- `FeedIsland.compose()` is the design's `Sa()`: always composes, band kinds
  `img`/`text`/`mixed`, `--cols` from the viewport (3/2/1), and a resize
  handler recomposes at the 900px/680px breakpoints.
- Section mode: `pi()` with a per-section `leadCount` (new `sections[].leadCount`
  in the profile → manifest; the design's `lead_count`).
- CSS: `.wire-band` uses `repeat(var(--cols), minmax(0,1fr))` (the design's rule);
  the CSS media column overrides are gone (they fought `--cols`); the section's
  items container becomes `display:block` once it holds bands (the design's
  `.wire-grid.wire-bands`), and the section page's main measure is released so
  its `.wrap` is the 1320 measure (columns 420px, was 398px).
- Section "Load more" now re-renders the first `shown` items and recomposes
  (the design's `f.slice(0, i)`) and hides emptied band/col wrappers.

**Verified in a local build (Playwright):**
- filtered wire views keep bands: `ai` 3× `wire-band-text`, `market` 1×
  `wire-band-img`, `cannabis` 1× `wire-band-text`, `crypto` 1× `wire-band-mixed`,
  all `--cols:3` at 420px columns; `/news/?topic=ai` same.
- section feeds compose: `culture` 2× `wire-band-text` — **exactly the design's
  output** (6 cards, "6 of 27 headlines", 420px columns); `business` 2 bands,
  `wellness` mixed + text, `grow` 3 text, `recipes` 2 text.
- mobile 390px: `--cols:1`, single column, no horizontal overflow.
- `forge verify --minimal` → **13/16**, class coverage 199/199; unit tests
  (wp-loader, class-audit, feeds, scaffold, story-components) → 242 passed.

### 8.22 Nineteenth increment — the remaining chrome: wire live-refresh, section disclaimer, dose link, advertise, news-card (2026-12-25)

The class-set diff between the rendered design (`nugl.com`) and the forged
build named a final set of design elements the template did not carry yet.
Each was measured against the SPA bundle (`main.a400f807.js` +
`main.aab5f521.css`) before implementing.

**1. Wire live-refresh + feed state (design `ya` / `ba` / `Sn`)**

The design's wire top line carries a `.live-refresh` cluster: a `.feed-state`
(`.feed-dot` + state label — Updating / Connected / Saved edition /
Unavailable) and a `.refresh-button` (a rotate-cw icon, disabled while
loading). The footer's first line is the status message
("Fetched just now. Refreshes every 5 minutes." / "Last successful
retrieval …" / "News wire temporarily unavailable.").

- `WireBand.astro`: the old static `.live-state` span is replaced by
  `.live-refresh` (`.feed-state` + `.refresh-button`), and the footer gains a
  `[data-wire-status-note]` first line.
- `FeedIsland.astro`: publishes its state (`data-feed-state`, a bubbling
  `feed:state` CustomEvent) and exposes `itemsEl.__feedRefresh = load`; the
  resize listener is bound once (`__resizeBound`) so a refetch never re-binds.
- The update path sets `aria-busy` and disables the button; the spin is
  `prefers-reduced-motion: no-preference` only.
- CSS: `.live-refresh`, `.live-refresh .feed-state/.feed-dot/.feed-state.live
  .feed-dot`, `.refresh-button`. Scoped under `.live-refresh` so the wire
  panel's own `.feed-state` markup is untouched.

**2. Per-section feed disclaimer (design `hi` map)**

The design maps a section to a legal note in the section-feed footer:
business "Market and company headlines are third-party news, not financial
advice."; wellness "…not medical advice. Consult a qualified healthcare
professional. Follow the laws where you live."; recipes "Know your dose,
start low and go slow…". The footer base line also swaps for recipes
("Recipes link to their original creators.").

- `ForgeSectionLanding.disclaimer` (profile → manifest) and the matching
  `SectionLanding.disclaimer`; `sites/nugl.json` carries the three notes.
- `SectionWirePage.astro` renders `<span class="feed-disclaimer"
  data-testid="section-feed-disclaimer">` under the base line, and swaps the
  base line when `sectionSlug === 'recipes'`. CSS: `.feed-disclaimer`.

**3. Archive newsletter on `/latest/` (design `qi` → `Nr`)**

The design's archive page ends with the newsletter band. `latest/[...parts]
.astro` now renders `<NewsletterBand feed={wireFeed} />` under the grid (the
wire feed's name from the manifest; no feed declared → the band's copy-only
state).

**4. Recipe "Check the dose →" link (design `Jr` + `fi`/article)**

The design appends `<a class="dose-link" data-testid="recipe-dose-link">
Check the dose →</a>` to recipes-section feed cards and to recipe articles;
the href is `/tools/edible-dosage-calculator?tab=thc&ft=<oil|butter>&fat=1
&fatu=cup&from=<title 140>&fromUrl=<url>` (oil when the title reads
oil/gummy/tincture/coconut/olive/mct and not butter).

- `lib/dose-link.ts` (`doseHref`) is the pure helper; `FeedIsland` gains a
  `doseLink` prop (set by `SectionWirePage` for `sectionSlug === 'recipes'`)
  and appends the link on the card; `PostDetail` appends it when the post
  carries the recipes section's category. CSS: `.dose-link`.
- Note: the recipe article is still the generic `PostDetail` (the designed
  article-reading template — `article-body` / `medical-note` /
  `article-source` — is a separate, larger component gap, not in this
  increment).

**5. Advertise page (design `vs` + `gs`)**

The source WordPress `/advertise/` page carries an empty body (`<p></p>`),
while the design renders it from its SPA bundle: the header ("Partner with
NUGL" / "Be part of the conversation."), the two-column `advertise-layout`
(the 4-card `format-grid` + the "Who reads NUGL" `dialog-callout` on the
left; the `enquiry-panel` with the enquiry form on the right), the interest
options from `/api/v1/enquiries/options`.

- `AdvertisePage.astro` carries the copy, the format cards, the callout and
  the enquiry form (fields name/email/company/interest/budget/timing/message,
  `hp-field` honeypot, `privacy_ack` consent, `field-error`, the receipt).
  `PageDetail` selects it by slug via `DESIGNED_SLUGS` (same approach as
  `LegalPage`).
- The form posts through the forge's form transport when `manifest.forms`
  is set (bridge or direct); with none configured it answers the submit
  with "Enquiries are not connected yet" instead of posting to a dead URL.
- CSS: `.advertise-layout`, `.format-grid`, `.format-card`, `.enquiry-panel`,
  `.enquiry-form .form-grid`, `.form-field`, `.hp-field`, `.field-error`,
  `.receipt`.

**6. `news-card` alias + `has-img` / `is-text` state**

The design's cards carry `news-card` (the wire `wa` and the section `fi`:
`news-card feed-card has-img|is-text`). `FeedCard.astro` and the island's
card HTML now carry the alias + state class (no CSS targets the state class
in the forge — the alias is for class-set parity and future selectors).

**Still open (larger, not this increment):** the front-pages world viewer
(`/api/v1/front-pages?scope=world|business`, `fp-*` / `fpv-*` — a separate
feed source and an interactive zoom/lightbox stage; the world pills were
already removed from `/news/` in §8.19), the designed article template, the
archive sort `<select>` on `/latest/`, and the recipes `calc-promo` band
(the compact dosage calculator on the recipes section page).

**Verified:** `npm run typecheck` clean; unit tests `feeds-island` (7),
`parity-followups` (4), `feeds`/`feed-audit` (35), `scaffold` +
`story-components` + `feeds` + `feed-audit` (188) pass.

### 8.23 Twentieth increment — the designed article template and the archive sort (2026-12-25)

Two remaining design surfaces: the article READING page and the archive
toolbar's sort select.

**1. The designed article template (`NuglArticle.astro`)**

The design's article route (`os()` in the bundle) is a full reading page the
forge was still rendering through the generic `PostDetail` (h1 + date +
featured image + body):

- a fixed `.reading-progress` bar (the scroll fraction of `.article-reading`);
- `.breadcrumbs` (The Edit / Section / story title);
- `.article-header`: the eyebrow (`Section / NUGL original`), a 52px title, the
  `.article-summary`, and the `.article-byline` (`.article-author` with the
  `.avatar` initial + `By …` + `<time> · N min read`, and the `.article-tools`
  Save + Share buttons);
- the `.article-hero` image + the `.article-credit` line;
- the `.article-reading` two-column grid: `.article-body` (`.article-content`
  typography — drop-cap, h2/h3, blockquote, lists, tables, iframes — plus the
  recipe `.dose-link` and the `.article-source` line) beside the sticky
  `.article-aside` ("Keep an open mind. / Your next perspective." + the
  `data-action="brief"` button that opens the existing brief dialog);
- the `.more-stories` related grid (same-category posts, 3 max).

Wired in `PostDetail` when `home.layout === 'nugl-wire'` (the designed layout
gate the home uses); the generic post page stays for every other profile.
Derived fields: reading time ≈ words / 200 (min 1), section title and category
links from `manifest.sections` (a category that maps to a section links
there, else `/category/<slug>/`), related from the post collection. The
design's press/sponsored label flags and medical note are SPA-only fields the
forge source does not carry — the label renders "NUGL original".

CSS: the article classes (`.article-page`, `.article-reading`,
`.article-header`, `.article-byline`, `.article-author`, `.avatar`,
`.article-tools`, `.article-hero`, `.article-credit`, `.article-content`
prose rules, `.article-aside`, `.article-source`, `.medical-note`,
`.more-stories`, `.press-tag`, `.sponsored-tag`, `.reading-progress`) at the
design's values, plus the 900px / 680px breakpoints.

**2. The archive toolbar sort (`PageToolbar` + `/latest/`)**

The design's `qi()` archive toolbar is the count line + the `select-wrap`
sort select ("Newest first / Oldest first", chevron). `PageToolbar` gains a
`sort` prop that renders that markup (`data-archive-sort`, `data-testid=
"list-sort"`); `/latest/` passes it and an inline script reorders the
server-rendered `.story-grid` by each card's `data-date` (the section sort's
approach — no query string, no refetch). CSS: `.page-toolbar:has(.select-wrap)`
and `.select-wrap`.

**Verified:** `npm run typecheck` clean; full forge unit suite (excl. e2e)
3067 passed; the `forge-e2e` designed-home test (scaffold → `astro check` →
build with the `nugl-wire` layout, which now renders the article template for
its flat posts) passes.

### 8.24 Twenty-first increment — the recipes calc-promo band (2026-12-25)

The recipes section page carries a dosage-calculator promo band the forge was
missing (the design's `Hi()` + compact calculator `$i` + `Fi()` footer).

**What the design renders (from the bundle):**

- `.calc-promo` — the head: eyebrow "NUGL tool · THC + CBD", h2 "Edible dosage
  calculator", the lede "Estimate your edible's strength and find a cautious
  starting dose." + the "Open the calculator" black-button → `/tools/
  edible-dosage-calculator`;
- the **compact** calculator (`.calc.calc-compact`, `data-testid=
  "thc-calc-compact"`): flower amount + unit (g/oz), THC %, butter/oil amount
  + type (butter/oil) + unit (cup/tbsp/tsp/ml/g), servings;
- the live result (`.calc-result`): a big per-serving mg number, the dose band
  (Low ≤ 2.5 / Moderate ≤ 10 / Strong ≤ 20 / Very strong — above most starting
  doses), the > 10 mg cap callout, the stats (total in batch, per tbsp, per
  tsp), the estimate note, and the "Full calculator & dose guide →" link +
  Reset;
- the `.calc-footer` disclaimer.

**The math (design's `Yr` defaults, `Fr`/`Dr`/`qr` conversions, `ni()`):**
defaults 7 g flower / 18% THC / decarb 0.88 / infusion 0.70 / 1 cup butter /
12 servings; `total = flower_g × thc% × 0.88 × 0.70 × fat_tbsp`,
`perServing = total / servings`, `fat_tbsp` from cup 16 / tbsp 1 / tsp 1/3 /
ml 1/14.787 / g 1/14.2 (butter) or 1/13.6 (oil), flower oz 28.3495 g.

**Shipped:** `CalcPromo.astro` (head + compact form + result + footer, an
inline script computes + validates + resets), rendered by `SectionWirePage`
when `sectionSlug === 'recipes'` (between the section-feed and the section
stories — the design's order), and the `calc-*` CSS (design values, with the
band classes). 

**Not carried:** the design's full calculator page (`/tools/edible-dosage-
calculator` tabbed calculator with decarb/infusion/used, the dose guide, the
share/print label) remains the forge's simpler `EdibleDosageCalculator`.

**Verified:** `npm run typecheck` clean; full forge unit suite (excl. e2e)
3068 passed; the `forge-e2e` designed-home scaffold + `astro check` + build
passes (CalcPromo.astro compiles in the template).

### 8.22 Nineteenth increment — the front-pages world viewer (`/front-pages?scope=`), the design's `pa()` / `da()` / `ca()` (2026-12-25)

The last remaining item of the parity loop: the design's **world viewer**
(`/news/?topic=frontpages`, `/news/?topic=business`) — a horizontally-scrolling
track of newspaper front-page covers that opens a zoomable, pannable lightbox.

**Design contract (extracted from the SPA bundle):**

- The two world pills are NOT wire categories. They read `GET /front-pages?scope=world`
  (the `frontpages` pill) and `?scope=business` (the `business` pill) — a separate
  upstream from `nugl.ai/api/news`. The API answers:
  `{ scope, state, message, retrieved_at, upstream_updated_at, total, country_count,
  countries:[{name,count}], items:[{publication, country, image_url, detail_url,
  freshness}], rights_url }`.
- `frontpages` (scope `world`): country filter pills (`All N` + one per country with
  its count), a `fp-bar` (total `"N covers · M countries"` / `"N covers · <country>"`,
  a search field with 150 ms debounce, prev/next scroll buttons), and a
  `fp-track` of `fp-card`s (180×250 cover, name, country, `· older edition`).
- `business` (scope `business`): no country pills; total `"N covers · World Business"`.
- Search: NFD-normalised, case-insensitive substring on `publication` (and on `country`
  in `frontpages`); total becomes `"N matches for 'q'"` / `"No newspapers match 'q'"`;
  a `fp-empty` block with Clear search.
- Tapping a cover opens a native `<dialog class="fpv">` (`showModal()`):
  publication + `older edition` badge, `country · Edition · N / total`, a publisher
  domain link resolved from `GET /front-pages/publisher?slug=<detail_url tail>`
  (`{website, domain}`), a zoomable/pannable stage (wheel/drag/pinch, 1–4×, double-click
  toggles 2.5×, zoom pill −/100%/+/reset), prev/next arrows + ←/→ keys, a footer with
  the hint + copyright note, share (native share → X → FB → copy), a `fpv-source`
  (`detail_url`) and a `fpv-visit` (`domain` / `detail_url`).
- `?fp=<scope>&pub=<slug>` deep-links straight into the lightbox
  (`slug = nfdLower(publication).replace(/[^a-z0-9]+/g,'-')`).
- Fail-soft: unavailable → `"Front pages temporarily unavailable."`, never a broken band.

**Forge seam — a feed is a feed:** the two world sources are declared as feeds in
`sites/nugl.json` — `frontpages` (`…/front-pages?scope=world`) and `frontpages-business`
(`…?scope=business`) — with the allowlisted item keys and the cover image host
(`img.giornalone.it`) in `imageHosts`, so the emitted `/api/feed/<name>` route owns the
CSP-safe fetch, the TTL cache and the fail-soft exactly as the wire does.

**Envelope metadata (`meta`):** the front-pages API ships `scope`, `state`,
`countries`, `country_count`, `rights_url`, `retrieved_at`. The emitted feed route
previously projected only `items`. A feed may now declare `meta: string[]` — the
top-level envelope keys copied into the route's response (`{ items, total,
retrieved_at, stale, meta:{…} }`); absent → unchanged shape. `countries` is the one
envelope key the country pills need.

**Template:** `FrontPagesViewer.astro` (the design's `pa()` + `da()` + `ca()` in one
inline island, no client framework) + `fp-*` / `fpv-*` CSS ported verbatim from the
design; the `world` pills in `NewsPage.astro`'s `WireBand` become a second feed panel
(`data-frontpages=<feed>`) mounted by the page, and the `topic=frontpages|business` deep
link opens it. No client framework, no `client:*` hydration — the template's CSP stays
`connect-src 'self'`.

**Verified:** unit tests (`feeds.test.ts` meta projection; `frontpages` viewer tests),
hermetic fixture mode (`WP_FIXTURE_FEED=front-pages` serves the exact world + business
envelope shapes), a build asserting the viewer markup + the `meta.countries` hand-off,
and the class-audit passes with the new `fp*`/`fpv*` classes.

**Actual verification:** the feed e2e (`tests/forge-e2e.test.ts` — "scaffolds a managed feed profile") now also declares a `frontpages` feed with `meta` and asserts the route projects `meta.countries` / `country_count`; `tests/frontpages-viewer.test.ts` pins the viewer markup, the class→CSS coverage and the `/news` wiring (6 cases); a hermetic `sites/nugl.json` scaffold → `astro check` (0 errors) → `astro build` renders both `.frontpages-viewer` sections (hidden by default) and both world pills on `/news/`; `npm run test` (non-e2e) 3074 passed.

### 8.25 Twentieth increment — the tabbed edible-dosage calculator page (2026-12-25)

The design's `/tools/edible-dosage-calculator` is a **tabbed** tool (the SPA's
`Bi()` shell + `$i()` THC / `Ai()` guide / `Ui()` CBD panels + `Fi()` footer +
`Ci()` label dialog). The forge still had the plain 3-field island
(`EdibleDosageCalculator`), so `/tools/edible-dosage-calculator` now renders
`DosageCalculatorPage.astro` — the full design surface.

**Design contract (from the bundle):**

- Header: eyebrow "NUGL tools", h1 "Edible dosage calculator", tagline; the
  `calc-from` note from `from`/`fromUrl`/`ft` query params.
- `calc-tabs` tablist — `thc` "Homemade THC edibles", `guide` "Starting dose
  guide", `cbd` "CBD products" — WAI-ARIA tabs (roving `tabindex`,
  `aria-selected`, `aria-controls`, `tabpanel` `aria-labelledby` + `tabindex=0`,
  ←/→ wrap, Home/End).
- THC form (full): flower + unit (g/oz), THC %, decarb %, infusion %, fat +
  fatType (butter/oil) + fatUnit (cup/tbsp/tsp/ml/g), used + usedUnit,
  servings; result — per-serving mg, dose **band** (≤2.5 Low, ≤10 Moderate,
  ≤20 Strong, else Very strong), 10 mg cap callout, total / per-tbsp /
  per-tsp, "servings needed for N mg", notes; actions share / print label /
  reset.
- Guide: radio experience profiles (never 1–2.5, occasional 2.5–5, regular
  5–10, high 10–20 mg), "wait at least 2 hours" callout, safety list + poison
  control tel.
- CBD: bottleMg/bottleMl/drops/pieceMg/target → mg/ml, per drop, ml/drops/
  pieces for the target; safety list; print label / reset.
- Print-label dialog (the design's `Ci`/`Si`): name/date/4-per-page/print,
  label card (big number, stats, warning, footer URL).
- Persistence: `localStorage` `nugl-dosage-thc-v1`; share/deep-link restores
  from query params (`ft,fl,flu,thc,dc,inf,fat,fatu,used,usedu,srv,tgt`).

**Forge implementation:** `DosageCalculatorPage.astro` (one inline island, no
client framework — same `connect-src 'self'` rule); a native `<dialog>` for the
label dialog; field errors are `role="alert"`-style help text linked by
`aria-describedby`, inputs carry `aria-invalid`; results are
`aria-live="polite"`. Also carries the recipe `from` back-link and the
"Adjust in the full calculator" notes. Kept `EdibleDosageCalculator.astro`
(the §1.4 vocabulary component) in place.

**Verified:** `tests/dosage-calculator-page.test.ts` (8: tabs/roles, THC/guide/
CBD fields, the design math constants + bands, the label dialog, footer/
persistence, class→CSS coverage); a hermetic `sites/nugl.json` scaffold →
`astro check` (0 errors, 192 files) → `astro build` renders
`/tools/edible-dosage-calculator/` with the tablist + panels; a Playwright pass
of the built server confirmed the default math (64.7 mg, Very strong), tab
switching, guide profile change, CBD per-ml, the `aria-invalid` on an empty
THC field and the label dialog opening.

### 8.26 Twenty-first increment — the article press/sponsored label + medical note, derived from the source (2026-12-25)

The designed article template (§8.23) always rendered the label "NUGL original"
because the press/sponsored flags and the medical note are SPA-only fields the
forge source was assumed not to carry. Checking the WordPress source
(staging.nugl.com REST): it carries BOTH — a **`Press Release` category** (slug
`press-release`) and a **`sponsored` tag** — and the design's label is derived
from them (`Bn()`: `is_press_release` → "Press release", `is_sponsored` →
"Sponsored", else "NUGL original").

- **Loader** (`lib/wp-loader.ts`): `extractTagSlugs()` reads `post_tag` term
  slugs from the same `_embedded['wp:term']` payload the categories come from;
  the entry frontmatter gains `tags`, `isPressRelease` (the
  `press-release` category), `isSponsored` (the `sponsored` tag) and
  `medicalNote` (source meta `medical_note`, or a top-level field). All flags
  stay `undefined` when the source has no `_embed` (no false positives).
- **`NuglArticle.astro`**: the label is derived (`Press release` / `Sponsored`
  / `NUGL original`), the label span carries `press-tag` / `sponsored-tag`, a
  `medical-note` renders only when the post carries one, and reading time
  prefers a source `readingMinutes` when present (else words ÷ 200).
- **CSS** for `.press-tag` / `.sponsored-tag` / `.medical-note` already existed
  (§8.23) — the label is visible text (not a CSS pseudo-element), matching the
  disclosure guidance for sponsored content.
- **Fixture + e2e**: the hermetic fixture gains a press-release post carrying a
  `sponsored` tag + a `medical_note`; the designed-home e2e now asserts the
  built article page renders "Press release" with `press-tag` and the
  `medical-note`, while an ordinary post keeps "NUGL original".

**Verified:** `tests/article-labels.test.ts` (4) + `tests/wp-loader.test.ts`
(+4 derivation cases, 59 total); a hermetic build's `/acme-wellness-announcement/`
article page carries the Press release label, `press-tag` and `medical-note`;
the designed-home e2e passed; non-e2e suite 3090 passed.

### 8.27 Twenty-second increment — the article section derived from the source categories via profile-declared aliases (2026-12-25)

The designed article (§8.23) derives the section name from the post's
`categories` against the profile's `sections[]` by exact `category` equality.
Real staging posts carry free-form WordPress category slugs
(`cannabis-industry, featured, legalization, medical, policy-legalization`), so
no section matched and the eyebrow/breadcrumb fell back to the raw first
category title-cased with its hyphen kept — `Cannabis-Industry / NUGL original`
— while the design's API reports `section: "Wellness"` for that story.

The design's section assignment is server-side (not in the SPA bundle:
`sectionOf` / `section_map` / `category_map` are absent), and the section feeds
are external news rather than archive posts, so the mapping cannot be scraped —
the profile declares it.

- **Type** (`lib/types.ts`): `ForgeSectionLanding.categories?: string[]` — the
  post-category slugs that also belong to this section (aliases).
- **Scaffold** (`lib/scaffold.ts`): `declaredSections` carries the alias list
  into the manifest's `sections[]` (byte-identical when absent).
- **Profile** (`sites/nugl.json`): each section gains a `categories` alias list
  (its primary `category` first, then the WP categories/tags that map to it):
  - business → `business, cannabis-industry, industry, economics, politics, policy-legalization, press-release, product-review, cannabis-business`
  - culture → `culture, entertainment, events, pmg-digital-magazine, digital-archive`
  - wellness → `wellness, medical, cbd, science, education, psychedelics, vaping`
  - grow → `grow`
  - recipes → `cooking`
- **Shared resolver** (`templates/blog/src/lib/article-section.ts`):
  `resolveArticleSection(categories, sections)` matches the first post term (in
  the post's own category order — its editorial priority) that a section claims
  by primary category or alias, and returns `{ title, href, slug, match }`.
  `titleCaseSlug()` splits `[-_\s]+` and capitalises each word so the fallback
  reads `Cannabis Industry`, not `Cannabis-Industry`. `articleCategoryLinks()`
  applies the same primary/alias matching so "Filed under" links a mapped
  category at `/section/<slug>/` and anything else at `/category/<slug>/`.
- **`NuglArticle.astro`** uses both helpers — the eyebrow, breadcrumb and the
  "Filed under" links all resolve through one definition.
- **Tests**: `tests/article-section.test.ts` (10) covers alias matching in post
  order, primary matching, the title-cased fallback, empty categories, the
  `sectionClaimsCategory` / `titleCaseSlug` / `articleCategoryLinks` contracts,
  and the nugl profile's alias lists; the designed-home e2e now declares a
  section whose alias claims the fixture's `grow` post and asserts the built
  article renders `Wellness / ` with a `/section/wellness/` breadcrumb.
- **Gotcha** (`.agents/skills/mcp-ai-wpoos-astro-forge/reference/gotchas.md`).

**Verified:** `npm run typecheck`; `npx vitest run tests/article-section.test.ts`
(10 passed); non-e2e suite 203 files / 3100 passed; designed-home e2e passed
(183s, hermetic fixture).

### 8.28 Twenty-third increment — the JSON-LD-only image URL is collected and re-pointed (2026-12-25)

The production build's `forge compose` reports `assets.dead-cms-path` errors for
~200 archive articles: a single `https://staging.nugl.com/wp-content/uploads/…`
URL left in each page's `BlogPosting` JSON-LD `image`. Every visible image was
already localized (Astro `<Image>` → `/_astro/…webp`; body images → `/media/…`),
so the check was flagging a URL the localizer deliberately did not collect.

**Root cause.** `collectAssetUrls` collects `<img>/<source>/<video>/<link>/<meta>`
and CSS `url()` — never a JSON-LD `<script>` body. A post's featured image is
rendered through Astro's `<Image>` to `/_astro/…` (so the raw `featuredImage`
URL is not in the markup), which leaves the JSON-LD `image` as the only place
the raw source URL appears → it never enters the localize map → the JSON-LD
rewrite (which re-points map keys at `ASTRO_SITE`) has nothing to match → the
source URL survives (schema.org needs an absolute URL, so this is exactly the
cut-over dead image the rewrite block warns about).

**Fix (generic — all templates that emit JSON-LD `image`: BlogPosting, Article,
Product, shop ItemList).** `templates/blog/scripts/media-localize-lib.mjs`
gains `collectJsonLdAssetUrls(html)` — walks each `application/ld+json` block
for an absolute URL whose path is a WordPress asset path (`wp-content` /
`wp-includes`, or a Photon upload) and hands it to `collectAssetUrls`; non-asset
JSON-LD strings (`@id`, `url`, `sameAs`) are never collected. The existing
`rewriteHtml` JSON-LD pass then re-points the URL at `${ASTRO_SITE}/media/…`
(managed/proxy mode) or the localized path (localize mode).

**Tests.** `tests/media-localize.test.ts` +5: collects a JSON-LD-only
wp-content URL, ignores a non-asset JSON-LD url, handles the escaped-slash
serializer form, confirms `collectAssetUrls` includes it, and that `rewriteHtml`
re-points it at `siteOrigin`. The designed-home e2e asserts the built article's
`"image":"…"` does not match `/wp-content/` and does match `/media/`.

**Gotcha** (`.agents/skills/mcp-ai-wpoos-astro-forge/reference/gotchas.md`).

**Verified:** `npm run typecheck`; `tests/media-localize.test.ts` 86 passed;
non-e2e suite 203 files / 3105 passed; designed-home e2e passed (166s,
hermetic fixture — the JSON-LD assertion held).

### 8.29 Twenty-fourth increment — the shop paginates 24 per page (2026-12-25)

The design's `/shop` is a product grid paginated **24 per page**: its bundle calls
`Pagination` with `pageSize: 24` and renders `nav.pagination` (`data-testid`:
`pagination` → `pagination-prev` outline button "Previous" · `pagination-status`
"Page X of Y" · `pagination-next` black button "Next +"), and the meta row shows
the total (`data-testid="shop-count"`: "155 products · Prices in USD · checked …").
The forge rendered all 155 products on one page (143 KB HTML, ~7x the design's page
weight) with client-side filtering only.

**Industry standard (researched):** paginate with crawlable path-based URLs (~24–48
products per page — the sweet spot), each page self-canonical (never canonicalise
page 2+ to page 1), `rel=next/prev` as a hint — exactly the forge's existing
`/latest/page/N/` pattern.

- **Route**: `pages/shop.astro` → `pages/shop/[...parts].astro` with
  `getStaticPaths` producing `/shop/` (page 1) + `/shop/page/N/` (page ≥ 2). The
  prerender walk gives it `prerender = true` in SSR mode. Data helpers live in
  `lib/shop-loader.ts` (`isDesignedShop`, `shopCollection`, `loadShopProducts`) —
  Astro hoists `getStaticPaths`, so it can only call imported functions.
- **`lib/shop-paths.ts`**: `SHOP_PAGE_SIZE = 24`, `shopPagePath(page)` (via
  `pagedPath`), `shopTitle(page)`.
- **`ShopGridPage.astro`**: `totalCount` across pages for the count line
  (`data-testid="shop-count"`), `page`/`totalPages` for the pager; renders the
  design's `nav.pagination` with real `<a href>` prev/next (disabled `<button>` at
  the ends). The chip/sort filters stay client-side over the current page's cards.
- **CSS**: `.shop-grid-page .pagination` (centred, gap 18px, margin-top 40px, muted
  13px) + the outline/black buttons, scoped so the archive pager keeps its layout.
- **Tests**: `tests/pagination.test.ts` +3 (24/page split of 155 → 7 pages,
  `shopPagePath`, `shopTitle`); the designed-home e2e asserts `/shop/` renders
  `shop-grid-page` + `shop-count` and no pager with the fixture's 3 products;
  `story-components.test.ts` route list points at the new route.
- **Gotcha** (`.agents/skills/mcp-ai-wpoos-astro-forge/reference/gotchas.md`).

**Verified:** `npm run typecheck`; `tests/pagination.test.ts` 7 passed; non-e2e
suite 203 files / 3108 passed; designed-home e2e passed (86s, hermetic fixture).

### 8.30 Twenty-fifth increment — the article's Open Graph / Twitter card (2026-12-25)

The design's article page emits `og:type=article`, an `og:image` (the article's
own image), `twitter:card=summary_large_image` + `twitter:image`, and the
`article:*` facts. The forged article (`PostDetail.astro`) emitted
`og:type=website`, no `og:image` / `twitter:image`, and `twitter:card=summary`.

**Industry standard (researched):** `og:type=article` + `article:published_time`
for editorial pages, an absolute `og:image`, and `twitter:card=summary_large_image`.
`Base.astro` already supported `ogType` and `article` props and derives
`twitter:card` from the presence of a social image; the article simply did not
pass them.

- **`PostDetail.astro`**: passes `ogType="article"` and `article` facts
  (`published`, `modified`, `author`, `section` via the shared
  `resolveArticleSection`) to `<Base>`. `ogImage` keeps the build-time `/og`
  card when the `ogImages` surface is on, else falls back to
  `post.data.featuredImage`. The localizer re-points `og:image` /
  `twitter:image` at the public origin's `/media/` path (its meta block already
  handles that), so the image is absolute and never the source host.
- **`tests/forge-e2e.test.ts`** (designed-home): asserts `og:type=article`,
  `og:image` + `twitter:image` absolute at the origin's `/media/`,
  `twitter:card=summary_large_image`, and `article:published_time`.
- **Gotcha** (`.agents/skills/mcp-ai-wpoos-astro-forge/reference/gotchas.md`).

**Verified:** `npm run typecheck`; non-e2e suite 203 files / 3108 passed;
designed-home e2e passed (79s, hermetic — the og meta assertions held).

### 8.31 Twenty-sixth increment — the shop in the sitemap (2026-12-25)

The shop route (`/shop/`, §8.29) was not listed in `sitemap.xml`, and its
paginated pages (`/shop/page/N/`) were not either. The design's shop is a real
indexable route, so a crawler had no path to it.

- `pages/sitemap.xml.ts`: when the profile has a products collection, the sitemap
  now lists `/shop/` plus `/shop/page/N/` for the designed site (paging is
  `pageCount(products.length, SHOP_PAGE_SIZE)`), mirroring the `/latest/` paging.
- `tests/forge-e2e.test.ts` (designed-home): asserts the built `sitemap.xml`
  contains `<loc>…/shop/</loc>`.
- **Gotcha** (`.agents/skills/mcp-ai-wpoos-astro-forge/reference/gotchas.md`).

### 8.32 Twenty-seventh increment — the Photon body-image `src`, and the
misleading "contrast failures" warning (2026-12-25)

The production `compose` reported 68 `assets.dead-cms-path` errors for `nugl`:
image URLs of the form `https://i0.wp.com/<sister-site>/wp-content/uploads/…`
(WordPress.com Photon copies embedded in old posts — nuglmagazine.com /
ggmag.com). These were **not** JSON-LD (§8.28) and **not** CMS-host uploads:
`proxyMediaPath` only proxies a pathname that starts `/wp-content/uploads/`, so
in proxy (managed) mode a Photon URL was `leftRemote` and its dead `src` stayed
in the page while the `srcset` candidate (a CMS path) was already `/media/…`.

- `templates/blog/scripts/localize-media.mjs` (proxy loop): when
  `proxyMediaPath(url)` is undefined, **repair** the URL with
  `resolveDownloadUrl(url, { cmsOrigin: origin, mediaHosts })` (Photon → the CMS
  uploads path) and re-try `proxyMediaPath` — so the Photon `src` is rewritten
  to `/media/<rest>` too. The CMS holds the same upload (verified: the `/media/…`
  candidate loads 200).
- `tests/localize-media-proxy.test.ts` +1: a Photon `src` is rewritten to
  `/media/…` (the Photon host gone from the HTML).
- **The "element-surface contrast failures" warning was misleading.** The
  workflow's rendered step says `|| echo "…found element-surface contrast
  failures"` on ANY non-zero exit from `compose --rendered` — which includes
  base composition errors (the 200 dead-cms-path errors), not only contrast.
  Live Playwright measurement of the NUGL home and `/about/` showed **0**
  failing contrast samples. The warning text now reads "compose reported
  composition/render errors (render.contrast, dead assets, etc.)".
- Proposal 229 §8.32 + gotcha.

### 8.33 Twenty-eighth increment — the design-section cleanup: semantic bands past
SPA wrappers (2026-12-25)

The `sites/nugl.json` design block carried **three bare band entries**
(`{ id }` — no anchor, no surface; `bandSource: "outline"`) and its
`design.outline` repeated them. They were the output of `semanticBands()` on
nugl.com's React `<main>`, whose direct children are
`<div class="wrap"><section class="cover …>`, `<section id="wire">`,
`<div class="wrap"><section class="section">…`. The semantic layer took the
**direct children** of `<main>` as the band list, so the two wrapper divs
became fact-less "bands" and the real `<section>` landmarks inside them lost
their identity (the third, the wire, kept its `id` as the anchor).

**Root cause fix (`lib/bands.ts`, `semanticBands`):** when the wrapper divs
hide section-level landmarks and the inner landmarks **out-number** the direct
landmark children, prefer the inner ones. A direct landmark child list is still
used when the direct children ARE landmarks (the existing two-section fallback
fixture). This is the generic SPA shape (React/Vue/Next) — nothing NUGL-specific.

- `lib/bands.ts`: `landmarksOf()` + `innerLandmarks()` helpers; the fallback
  condition in `semanticBands`.
- `tests/bands.test.ts` +2: the SPA-wrapped main descends to the 3 sections
  (one keeps `anchor: wire`); a direct landmark list is preserved.
- `sites/nugl.json`: `design.sections` / `design.outline` re-derived with the
  fixed walk — the three real sections (`4c60c7c` cover, `81c7c3f` wire,
  `4d64103` archive). Still `bandParity: false` (the designed home deliberately
  replaces the source outline; `review.bands` names the built bands).

**Verified:** `npm run typecheck`; `tests/bands.test.ts` 33 passed; the
band/design suites 175 passed; non-e2e suite 204 files / 3114 passed; designed-
home e2e passed (86s, hermetic — its scaffold + `astro check` + build still
green with the changed band walk).

### 8.34 Twenty-ninth increment — the contributors page lists the design's people
(Proposal 227 C3 decision, 2026-12-25)

`/contributors/` rendered "No contributors yet.". The staging WordPress source
blocks its users endpoint (`rest_user_enum_blocked`, 401) `_embedded.author`,
so `post.data.author` is always undefined. The **design** (nugl.com) has the
real list: its `/contributors/` page body (served by
`https://nugl.com/api/v1/resolve?path=/contributors/`) carries 16 people with
name, `/author/<slug>/` profile URL and avatar. The staging `contributors` page
body is an empty `<p></p>`.

**Decision (the C3 options):** declare the list in the profile
(`contributors`: `{ name, url?, avatar?, role? }` — a new `ForgeContributor`
type, emitted to the manifest only when declared so every other scaffold's
manifest stays byte-identical). The route reads it first, falls back to post
authors (a source that does embed them), then the notice. Emits schema.org
`ProfilePage` + one `Person` JSON-LD node per contributor.

- `lib/types.ts`: `ForgeContributor` + `SiteProfile.contributors`.
- `lib/scaffold.ts`: emit `contributors` to the manifest when declared.
- `templates/blog/src/pages/contributors/index.astro`: manifest list → post
  authors → notice; `Person`/ProfilePage JSON-LD.
- `sites/nugl.json`: the 16 people from the design's contributors page body.
- `tests/contributors-scaffold.test.ts` (3: manifest emits the list; absent →
  no manifest key; the route reads the manifest + emits `Person`).

**Not built:** `/contributors/<slug>/` — the design's author URLs point at the
old `nugl.com/author/<slug>/` archives, which the SPA does not serve today
(404); linking to a dead route would be worse than linking to the source
archive the design itself links to. Revisit only when the staging source
exposes author profiles.

**Verified:** `npm run typecheck`; `tests/contributors-scaffold.test.ts` 3
passed; non-e2e suite 204 files / 3114 passed; designed-home e2e passed (86s —
`astro check` accepts the rewritten route).

### 8.35 Thirtieth increment — the parity contract's first two findings fixed (2026-12-25)

The Proposal 230 visual contract (shipped in the same window, §9) measured the
live source vs the deployed forge site and named two real defects — the first
"looks off" values turned into numbers:

- **cover band padding** — source `.cover` has `padding: 0` all sides (990×744),
  the built `.cover.cover-wire` set `padding-block: var(--forge-space-lg, 2rem)`
  (32px top/bottom, card 990×697). The copy overlays the photo, so the padding
  inset the 1400/1000 card. Fix: `.cover.cover-wire { padding-block: 0 }` (the
  `.cover--carousel` rule already zeroed it, but `.cover.cover-wire` has the
  higher specificity and won).
- **topic pill font-size** — source `.wire-mini-topic` is 12px / 18px, the
  template had 0.625rem (10px) / 1.6 → `font-size: 0.75rem; line-height: 1.5`.

Both are CSS-only (templates/blog/src/styles/global.css). The contract's other
findings are advisory off-scale warnings (wire 43/47, archive 58, shop 57 —
real source values, intentionally left).

**Verified:** `npm run typecheck`; non-e2e suite 207 files / 3141 passed;
designed-home e2e passed (88s). Re-running `verify`/`review --loop` on a fresh
NUGL build confirms the two `parity.delta` fails clear.


### 8.36 Thirty-first increment — archive pagination uses the design's markup (2026-12-25)

The Proposal 230 per-page contract measured the NUGL archive pages
(`/latest/`, `/section/*`, `/category/*`) against the live source and found the
generic `Pagination.astro` (plain `← Previous` / `Next →` links, 32px margin-top,
16px gap) where the design renders `outline-button Previous`, a `Page X of Y`
status span, and `black-button Next +` at 40px margin-top / 18px gap. The same
component was also the reason `.page-toolbar` read 14px vs the source 16px and
`.page-header` had no bottom margin (0 vs 28px).

Fix: `templates/blog/src/components/Pagination.astro` now renders the designed
markup when the manifest declares a designed home layout (`home.layout ===
"nugl-wire"`) — the exact shape `components/shop/ShopGridPage.astro` already
uses — and `templates/blog/src/styles/global.css` gained the matching
`.site--designed-masthead .pagination--designed` block (gap 18, margin-top 40,
13px muted; `outline-button` / `black-button` 14px/700, min-height 44px; disabled
opacity .35). `.site--designed-masthead .page-header` gets `margin: 0 auto 28px`;
`.site--designed-masthead .page-toolbar` gets `font-size: 1rem`. Non-designed
sites keep the old pagination markup byte-for-byte.

**Verified:** `npm run typecheck`; targeted parity tests 83 passed; non-e2e suite
209 files / 3153 passed; designed-home e2e passed (116s).


### 8.37 Thirty-second increment — the designed site's 680px breakpoint (2026-12-25)

After #9142 deployed, the live per-page parity contract (source vs the built site,
at both desktop 1440 and mobile 390) closed its per-page fails on `/news/`,
`/contributors/` and the desktop archive pages — and surfaced the next class of
gap: the design has a **680px breakpoint the template never mirrored**. The
contract read `source=32px built=43px` and similar because source values are
responsive while the template had only the desktop values.

Source rules measured (via getComputedStyle on nugl.com at 390px):

| Element | Base | ≤680px | ≤1150px |
|---|---|---|---|
| `.live-section` (wire band) | `padding: 43px 0 47px; margin-top: 60px` | `padding: 32px 0; margin-top: 37px` | — |
| `.newsletter` | `padding: 44px; margin: 51px 0 56px` | `padding: 28px 23px; gap: 25px; margin: 35px 0 34px` | `padding: 34px; gap: 32px` |
| `.page-header` | `padding: 46px 0 30px; margin-bottom: 28px` | `padding: 30px 0 24px`; h1 49px; p 14px; eyebrow 10px | — |
| `.page-toolbar` | `gap: 20px` | `gap: 12px`; labels/spans 11px | — |
| `.pagination` | `gap: 18px; margin-top: 40px; font-size: 13px` | `font-size: 12px; gap: 10px` | — |

Also fixed: `.shop-grid-page .page-header` had `margin-bottom: 22px` (a stale
shop value; source shop is 28px) and won the cascade over the designed header
rule at equal specificity. Now 28px.

Changes (templates/blog/src/styles/global.css only): the shop header 22→28, and a
designed-scope `@media ( max-width: 1150px )` + `@media ( max-width: 680px )` block
under `.site--designed-masthead` mirroring the table above for `.page-header`,
`.page-toolbar`, `.pagination--designed`, `.shop-grid-page .pagination`,
`.newsletter-band` and `.live-section.band--wire`. Non-designed scaffolds untouched.

**Verified:** `npm run typecheck`; non-e2e suite 209 files / 3153 passed. The live
contract re-run after the deploy is the arbiter (expected: mobile fails clear;
desktop unchanged).


### 8.38 Thirty-third increment — the mobile nav panel and the rest of the 680px rules (2026-12-25)

After #9143 deployed, the live mobile contract (390px) closed the pagination /
shop-header / newsletter / toolbar / page-header fails and left 5:

| Target | 390px source | Built before |
|---|---|---|
| archive band `padding-top` (`.home-archive` ↔ `#edit`) | 37px | 58px |
| shop band `margin-top` (`.shop-section`) | 30px (padding 30px 0) | 57px (46/38) |
| site nav `position` / `z-index` (`.primary-nav`) | `absolute` / `31` (mobile panel) | `static` / `auto` |
| category `/category/business/` `.page-toolbar` font-size | 16px | 14px |

The source collapses the nav at 680px into an absolute panel (`display: none` →
`display: grid` with `.is-open`) behind a hamburger `button.menu-button` in
`.nav-inner { position: relative }`. The template had no toggle at all and kept a
horizontal scroller (and hid `.nav-end`). Also the source keeps the horizontal nav
until 680px — the 681–1150 range is gap 18px / links 13px — while the template
switched to a scroller at 1024px. And the new 680px `.page-header p` rule was
catching the `<p class="page-toolbar">` (rendered inside the `<header` on the
category page), pulling the toolbar to 14px.

Fix: `NuglMasthead.astro` gains the `menu-button` toggle + `id="primary-nav"` + an
inline script (toggle `.is-open`, `aria-expanded`, close the sub-menu on close,
Escape). `global.css`: `.menu-button { display:none }` + svg sizing base; the
63.99rem block becomes the source range rules (gap 18 / 13px links, `.nav-end`
kept); a 680px block for `.nav-inner`/`.menu-button`/the absolute `.primary-nav`
panel + `.news-menu` column/`.news-menu-panel` two-column/`.intelligence-link` 18px
+ wire label 9px; the `.page-header p` rule is now `p:not( .page-toolbar )`;
`.home-archive` padding-block-start 37px and `.shop-section.band--full` margin-top
30 / padding-block 30 at 680px.

**Verified:** `npm run typecheck`; non-e2e suite 209 files / 3153 passed; designed-home
e2e passed (117s).


### 8.39 Thirty-fourth increment — the class-set diff’s named elements: image labels + the mini-wire refresh (2026-12-25)

The Proposal 230 §11 class-set diff (live: 119 source tokens vs 233 built, 33
missing at 1440px) named candidates. Triage split them into rebuilt equivalents
(`story-image`→`story-card__image`, `newsletter`→`.newsletter-band`, `wire-grid`→`.feed-list`,…) and
**real missing elements**:

1. **The image-label badges** — the source’s archive story cards all carry an
   `image-label`: `NUGL original` for originals, `image-label press-label`
   (ink on lime) for press releases, `image-label sponsored-label` (pale gold)
   for sponsored, and `image-label play-label` (the 11px play glyph + text) on
   the video stories. The built archive rendered NO badge and the recipe band’s
   `Ganja Eats` was a plain `.image-label` (no play glyph).
2. **The mini-wire refresh control** — the source’s `aside.wire-panel` has a
   `button.mini-wire-refresh` (26px round, the 13px refresh glyph, `.is-spinning`
   for 0.8s while re-fetching) inside `.mini-wire-status`, and paints the panel
   `.is-collapsed` until the first list render.

Fix: `StoryCard.astro` gains `labelKind?: 'press' | 'sponsored' | 'play'` (emits
`image-label <kind>-label`, the play glyph for `play`); `StoryGrid.astro` gains
`badges?: boolean` (derives `press-release` > `sponsored` > `NUGL original` per
post) and the home archive grids pass it (`NuglWireHome.astro`); `RecipesBand`
passes `labelKind="play"`; `WirePanel.astro` gets the refresh button, the
`is-collapsed` start state and a re-fetch click handler (spinning state +
`paint()`), `global.css` gets `.mini-wire-refresh` (+ `mini-spin`) and the
`.wire-panel:not(.is-collapsed)` list rules (`min-width:681px` max-height 330
scroll; `max-width:680px` show-only-2 until expanded) + the label modifiers
(`.play-label` svg 11px, `.press-label` ink/lime, `.sponsored-label` #ffe38a).

**Verified:** `npm run typecheck`; non-e2e suite 210 files / 3160 passed;
designed-home e2e passed (147s).


### 8.40 Thirty-fifth increment — the footer addresses + the class-set ignore list (2026-12-25)

After #9147 the live class-set diff left 25 tokens: 20 rebuilt equivalents and
5 candidates. Triage found ONE real missing element:

- **`footer-addresses`** — the source’s `.footer-bottom` carries a full-width
  company-addresses line: `NUGL, Inc. (USA), 13771 Roswell Ave Suite F, Chino,
  CA 91701 · NUGL Inc. (Caribbean), 82 Lady Musgrave Road, Kingston 6, Jamaica`
  (10px muted, `flex-basis: 100%`, `order: 5`). The built footer had copyright /
  age / legal but no addresses.
- The other four are naming equivalents: `digest-head` ↔ `.digest__head`,
  `fin-note` ↔ `.mini-fin-note`, `topic` ↔ `.wire-mini-topic`,
  `wire-thumb-wide` ↔ the built wire card’s single image (different card shape).

Fix: `NuglFooter.astro` renders the `.footer-addresses` span between the age
note and the legal links; `global.css` adds `.nugl-footer .footer-addresses`
(muted, 10px/1.6, `flex-basis: 100%`, `order: 5`) and `flex-wrap: wrap;
row-gap: 10px` on `.nugl-footer .footer-bottom` (the source wraps the address
row underneath). `sites/nugl.json` `review.classDiffIgnore` now records the 25
known equivalents so `forge review --class-diff` reports only NEW candidates.

**Verified:** `npm run typecheck`; non-e2e suite 210 files / 3160 passed;
designed-home e2e passed (112s).


### 8.41 Thirty-sixth increment — the home wire band topic-mix + the section card formatting (2026-12-26)

The user reported the home wire band "images are not pulling in" and the section
cards "formatting looks off" (e.g. `Marijuana Grow Guides · 28d ago`). The source's
algorithm was read from the bundle (`main.a400f807.js`):

- **`ln(e)`** — round-robin interleave by category (`Map<category, items>`; push
  each group's n-th item per round).
- **`on(e)`** — one item per category (the first per category).
- **`cn(e, excludeCover)`** — when `excludeCover`, drop the `on()` items' publisher
  URLs; `radar = ln(rest).slice(0, 13)`; `news = e.filter(not in radar ∪ on)`.
- **The home band** (`Ca`, `excludeCover: fresh_cover.mode === "wire"`):
  `j = cn(w, excludeCover).news` → `k = ln(j)` → `N = k.slice(0, 12)`; `Sa(N,…)`.
  The **/news page** (`full:true`) is `w.slice(0, 12)` (the raw first 12 — all
  AI & tech, no images, the same on the source).

The built island took `all.slice(0, maxItems)` — the first 12 wire items are all
AI & tech and image-less, hence "images not pulling in". The radar panel
(`WirePanel.astro`) took the first 3 raw items too (all AI & tech) while the
source shows `on()` again via the same `cn` radar (one per category: AI, Digital
assets, Cannabis).

Fix: `FeedIsland.astro` gained `interleaveByTopic` (`ln`), `firstPerTopic` (`on`),
`wireMixList` (`cn`) + `wireMix`/`excludeCover` props; `WireBand.astro` passes
`wireMix` + `excludeCover`; `NuglWireHome` sets `excludeCover={coverFeed?.name ===
wireFeed?.name}`; `WirePanel.astro` uses the radar selection (exclude the
first-per-topic publishers, interleave, first 13, then `limit`).

**Section card formatting** (the source's `.section-feed .news-card` rules):

| Property | Source | Built before | Fix |
|---|---|---|---|
| topic label | `publisher`/`label` (“I Love Growing Marijuana”) | `categories[0]` (“Marijuana Grow Guides”) | `label || publisher` for the section feed |
| date | `Dec 1, 2026` (absolute) | `25d ago` (relative) | absolute date for the section feed |
| meta | muted, 10px | ink, 12px | muted, 0.625rem |
| topic colour | `#4d6b1d`, 800 | ink, 700 | `#4d6b1d`, 800 |
| title | 18px / 1.3, margin 8 0 6 | 18px / 1.25 | margin + 1.3 |
| card | border-TOP, padding 22/18 (18/16 is-text), min-height 153 | border-bottom, 16px | border-top + paddings + min-height |
| summary | 14px, margin 0 0 10px | margin 0 | 0 0 10px |
| source-link | `rgb(85,90,80)` 11px | ink 600 | gray 11px; is-text margin-top 2 |

**Verified:** `npm run typecheck`; non-e2e suite 210 files / 3160 passed;
designed-home e2e passed (111s).

---

## 8.42 — The wire feed URL: use the design's own API (`nugl.com/api/v1/wire`)

After #9160 merged, the live home band rendered **0 cards** on the forged site.
Root cause chain (verified against the live endpoints):

1. The profile's `wire` feed pointed at `https://nugl.ai/api/news` — a *different*
   feed. That endpoint now serves `{ai: 12, international: 29, jamaica: 9}` with
   only `ichef.bbci.co.uk` images, none of the declared `topics`
   (`cannabis,crypto,ai,market,psychedelics`) or `imageHosts`.
2. The emitted `/api/feed/wire` route applies its `topics` allowlist, which
   dropped `international`/`jamaica` → **only the 12 `ai` items survived**.
3. `wireMixList(excludeCover=true)` then computed `firstPerTopic` = 1 pin, `rest`
   = 11, `radar = interleave(rest).slice(0,13)` = 11, **`news` = 0** → empty band.

The design's own home band reads **`https://nugl.com/api/v1/wire`** (found in the
source bundle's resource timing + `main.*.js`: `cn(w,a).news` → `ln(j)` → `slice(0,12)`).
That feed serves 109 items with the five balanced topics and four image hosts:

```
cats  { ai: 21, crypto: 23, cannabis: 24, market: 19, psychedelics: 22 }
hosts { images.mktw.net 18, s3-images.ctmedia.io 10, cdn.decrypt.co 6, www.psymposia.com 5 }
```

With `excludeCover=true` the same selection now yields a topic-balanced band:
`excludeCover=true → out=91, slice12 cats=ai,crypto,market,cannabis,psychedelics,ai,...,
imgs=5` — images pull in again.

**Shape difference:** `/api/v1/wire` has no `source_url`/`url`/`content` — the
article link IS `publisher_url`. The island's href chain was `url || source_url ||
'#'` → the card linked to `#`. Now `url || source_url || publisher_url || '#'`
(island + `FeedCard.astro`), and `sourceName()` also derives from `publisher_url`.

**Changes:**
- `sites/nugl.json` `feeds[wire]`: `url → https://nugl.com/api/v1/wire`,
  `fields → id,source_type,title,category,publisher_name,publisher_url,image_url,published_at`,
  `imageHosts → s3-images.ctmedia.io,cdn.decrypt.co,images.mktw.net,www.psymposia.com`.
- `FeedIsland.astro` / `FeedCard.astro`: `publisher_url` added to the link + source-name fallbacks.

**Lesson:** a "feed renders empty / no images" symptom can be the wrong FEED URL,
not the selection or the island. Verify the endpoint the design actually reads
before tuning the selection.

---

## 8.43 — The feed band MODEL: full detail, variations, and a switcher

The design's band composer (`Sa` / `pi` / `ln` / `on` / `cn`) lived only inside the
Astro inline script. This increment makes it a **first-class model** with
**variations** and a user-facing **switcher**.

### The model (`lib/feed-band-model.ts`)

A pure, documented mirror of the design's React composer, in 3 layers:

| Layer | Function | What it does |
|---|---|---|
| SELECTION | `selectWireItems(list, selection, excludeCover)` | `interleaved` = `ln(cn().news)` (home), `latest` = raw newest-first (/news), `radar` = `on()` (one per topic) |
| COMPOSITION | `composeBands(items, cols, hasImg)` | walk 6 at a time; kind `img`/`text`/`mixed`; `cols=1` → ONE `flat` band; mixed leads with an image and pairs 2 text items |
| FULL | `composeFeed({items, cols, selection, excludeCover, leadCount, hasImg})` | select → compose, with the section lead band (`pi`) when `leadCount > 0` |

Helpers: `interleaveByTopic`, `firstPerTopic`, `radarSplit`, `columnsForWidth`
(3/2/1), `visibleCount` (12, or 4 on one column; `full` always 12),
`WIRE_SELECTIONS`, `WIRE_VARIATION_LABELS`.

`tests/feed-band-model.test.ts` — **12 tests** pin the algorithm's proof by
numbers (interleave order, radar split, kind inference, flat at cols=1, the
lead band, the responsive columns/counts).

### Variations (the switcher)

`WireBand.astro` gained a **segmented view switcher** (`data-wire-view-switch`):
**Topic mix · Latest · One per topic**. Each button is a 2-state toggle
(`aria-pressed`, the segmented-control pattern), the choice is persisted in
`localStorage["nvoos-forge-wire-view"]`, and it calls the island's new
`__feedVariant(selection)` which re-selects from the RAW list (`__feedRaw`) and
re-renders. The default selection is the profile's `home.wire.selection`
(`interleaved` on the NUGL home); `FeedIsland` accepts `selection` and defaults
`wireMix ? 'interleaved' : 'latest'`.

- `sites/nugl.json`: `home.wire.selection` is optional (defaults interleaved).
- `ForgeHomeFeedBand.selection?: 'interleaved' | 'latest' | 'radar'`; the
  scaffold keeps a valid value, ignores anything else.
- `.view-switch` / `.view-switch__btn` CSS (hairline track, active = ink; on the
  dark wire band it inherits the lime accent like the topic pills; full-width at
  ≤680px).

**Verified:** `npm run typecheck`; non-e2e 211 files / 3175 passed; the
designed-home e2e asserts the built home carries `data-wire-view-switch` +
`data-wire-view="latest"` and passes.

---

## 8.44 — The Shopify product POPUP (quick view)

The rail item opened a thin modal (image / title / price / link). The design
opens a full **product quick-view dialog** — the source's `dr` component (read
from `main.*.js`: `.quick-view-dialog` + `.qv`).

### The source popup (measured live + from the bundle)

- `.quick-view-dialog` (1080px, `#f6f6f3`, padding 22/28) with **`.dialog-top`**
  (h2 "Quick view" + close icon button).
- `.qv` grid `1.25fr / 1fr`, gap 36.
- **`.qv-stage`** (min-height 520): `.qv-nav.prev`/`.next` round nav arrows,
  `.qv-garment.side-front|back` with the hanger `.garment` + `.garment-wire`.
- **`.qv-info`**: `.qv-count` ("01 / 132"), `.qv-vendor` (#59712a, 10px 800),
  title 28px 800, `.qv-price` (sale word + `<s>` was-price), `.qv-sides`
  Front/Back tabs, `.qv-group` Colour + Size radiogroups (`.qv-chip` 20px pill,
  `.qv-size` 44px round, disabled = unavailable variant), **`.qv-add`**
  (Add to cart, 52px pill), **`.qv-buy`** (Buy now on shop.nugl.com), the
  `.qv-bag-link` View bag, `.qv-foot` (title + View product page).

### Data

The popup needs **variants / colours / sizes / front / back / compare_at_price**
— the forge's `products` feed (`/api/v1/products`) is lean (price_min, image,
handle). The full data lives on the **rail endpoint** `nugl.com/api/v1/shop/rail`
(132 items, 100 with `back`, 70 with `colors`, all with `sizes` + `variants`).

- `sites/nugl.json`: `products` `restBase` → `https://nugl.com/api/v1/shop/rail`.
- `lib/wp-loader.ts` `loadProductsApiEntries` reads BOTH shapes (`price_min` OR
  `price`, `garment_type` OR `type`, `image` OR `front`) and carries the rail's
  quick-view fields via the pure `railQuickViewFields(item)` (compareAtPrice,
  front, back, colors, sizes, variants, blurb) — `tests/wp-loader.test.ts`
  covers it.
- `NuglWireHome` / `ShopRail` `Product` carry the fields; each `.rail-item`
  gets `data-product-qv` (a JSON payload) + vendor/compare/front/back attrs.

### The rebuilt dialog

`ShopRail.astro` `<dialog class="quick-view-dialog">` mirrors the source DOM;
the inline script paints from `data-product-qv`: prev/next (modular), front/back
tabs, colour + size radiogroups (default = first available variant), price with
sale, add-to-cart (`localStorage['nvoos-storefront-cart-v1']` + a
`nvoos-cart-changed` event), buy-now permalink
(`<cartBase><variant_id>:1`, the source's `pn()`), View bag → the header cart
dialog, View product page. `.quick-view-dialog` / `.qv*` CSS reproduces the
source values (1080px, 1.25fr/1fr, 520px stage, 44px round sizes, 52px add).

**Verified:** `npm run typecheck`; non-e2e 212 files / 3180 passed; the
designed-home e2e asserts `quick-view-dialog` + `data-quick-view-add` and
passes; a full `forge.mjs sites/nugl.json` scaffold pulls the rail products.

---

## 8.45 — The live /shop/, section cards, rail foot and boxed newsletter fixes (2026-12-26, after §8.44)

Four defects were reported against the deployed build (`d848b3a832`) after
§8.44. Each was measured against the source (`nugl.com`) with Playwright +
computed styles before a line changed.

### 1. `/shop/` had NO product images — the cut-out transform had no route

Every one of the 24 `<img>` on the live `/shop/` was
`/api/v1/shop/cutout?src=<shopify photo>` (the rail API's `front` field for the
48 `flat_photo: true` items, a same-origin call to the design's own cut-out
BFF). On the forged runtime that path fell through the `/api/*` commerce proxy
to the CMS and answered WP `rest_no_route` **404** — so every grid card was
broken. The source's `/shop/` does NOT use the cut-out at all: its grid shows
the plain `cdn.shopify.com` photo (measured: `product-card img` =
`…jpg?v=…&width=540`); only the hanger RAIL and the quick view use the cut-out.

- **`lib/media-endpoints.ts`** (new) — `media.endpoints[]` on the profile:
  `{ path, upstream, param? = src, hosts? = media.hosts, ttl? = 604800,
  fallback? = true }`. `normalizeForgeMediaEndpoints` fails closed: managed
  tier only, `/api/<segments>` path, not a forge-owned route (`/api/health`,
  `/api/revalidate`, `/api/forms/submit`, `/api/preview`, `/api/manage/*`), not
  a declared feed path, https upstream (loopback only via
  `NVOOS_FORGE_ALLOW_LOOPBACK`), bare hostnames, ttl 60 s–30 d.
  `renderMediaEndpointTs` emits `src/pages/<path>.ts`: the route validates
  `src` against the https + host allowlist (loopback http for fixtures),
  forwards it to the upstream transform, requires `image/*` (an HTML holding
  page is rejected), keeps an in-process LRU (96 entries) for the ttl and
  answers `public, max-age=<ttl>, s-maxage=<ttl×30>, stale-while-revalidate=86400`.
  **Fail-soft:** when the transform fails (rate limit, 5xx, timeout, HTML) it
  serves the ORIGINAL photo (a 10-minute cache) so an image never 404s because
  the cut-out service is busy; `x-media-endpoint: transform|fallback` marks it.
- `lib/scaffold.ts` writes the route on the managed tier, includes it in
  `nvoos.generated.json`, and records `{path, hosts, ttl}` in `nvoos.json`
  (the upstream stays out of the public manifest).
- `sites/nugl.json`: `media.endpoints = [{ path: "/api/v1/shop/cutout",
  upstream: "https://nugl.com/api/v1/shop/cutout", hosts: ["cdn.shopify.com"] }]`.
- `lib/wp-loader.ts`: **`unwrapCutoutUrl()`** — `images[0]` is the plain photo
  (`src` inside the transform) so the `/shop/` GRID matches the source, while
  `front` keeps the cut-out for the hanger rail + quick view.
- `ShopRail.astro`: the rail now carries EVERY product (source: 135 — 87 PNGs
  + 48 flat-photo cut-outs) using `front ?? image`, with `is-cutout` for both
  PNGs and cut-out URLs (the PNG-only filter is gone — it existed because the
  cut-out path 404'd).
- `scripts/wp-fixture-server.mjs`: `/cutout` fixture (`WP_FIXTURE_MEDIA_ENDPOINT`
  `on`/`html`/`off`), used by the extended feed e2e test.
- Verified live against the real upstream on a local scaffold: 200 `image/png`
  127,721 B, `cache-control: public, max-age=604800, s-maxage=18144000,
  stale-while-revalidate=86400`, `x-media-endpoint: transform`; an off-list
  `src` answers 400.

### 2. Section wire cards — the unsized `source-link` svg and the hidden thumb

Live `/section/<slug>/` cards were ~650px tall with a 420px black diagonal
block: `.section-wire-page .source-link svg` had NO size rule (only the home
band's `.live-section` scope did), so the 24×24 icon stretched to the column
width. `.section-wire-page .feed-card__media { display: none }` also hid the
has-img card's photo (the source shows a 16:9 thumb). And the section band KIND
was wrong: the section page ran the home wire's six-item mixed window instead
of the source's section chunking.

| Property | Source (measured) | Fixed |
|---|---|---|
| source-link | flex, gap 7, 12px, `rgb(85,90,80)`, svg 13×13 | flex + gap 7 + 0.75rem + svg 13px (stroke 1.7) |
| card thumb | `.wire-thumb` 420×236 (16:9), bg `#f0f2ec`, margin 2/14 | `feed-card__media` block, 16/9, bg, margin 2 0 14; image cover |
| section bands | wellness `text[3] img[1] text[2]`, business `text[3] text[1] img[2]`, grow `text[2] text[3] text[1]`, recipes `img[3] img[3]` | `composeSectionBands()` (chunk by cols, lead first, kind per chunk) + `FeedIsland` inline mirror |

The home wire band keeps its six-item mixed window (`Sa()`), unchanged.
`tests/feed-band-model.test.ts` now pins the four measured section shapes; the
`composeFeed` lead path routes through the section chunking.
Also fixed a latent control-character bug in `FeedIsland.astro`: the dose-link
regex carried two `\x08` bytes for `\b` (`/oils?\b|gumm…/`).

### 3. The rail foot — a grid, a travelling thumb, the blurb, the arrow

Live `.rail-foot` was a shrink-wrapped flex row (472px wide, centred): the
progress track collapsed to 0px, the CTA printed the garment TYPE ("Tees")
instead of the product blurb, the link had no arrow and the progress fill was a
width bar (`1%`). The source (measured): `display:grid; grid-template-columns:
560px 140px 560px; gap:30px; align-items:end`; focus = name (20px) over price
(14px, `margin-top:5px`); progress = 140×2 track `#cfd3c8` with a 25%-wide
thumb that TRAVELS `translateX(0 → 300%)` (`300 × index / (n − 1)` — 6.716% at
index 3 of 135 on the source); CTA `max-width:330px; justify-self:end;
text-align:right` = blurb (13px) over the underlined link (12px, arrow 16px).

- CSS: the whole `.rail-foot*` block rewritten to those values.
- `ShopRail.astro`: `data-product-copy` + the SSR copy use `blurb ?? type`;
  `rail-shop-link` gains the arrow svg; the script sets
  `progress.style.transform = translateX(ratio × 300%)`.

Local scaffold measurements after the fix: grid `560px 140px 560px`, gap 30,
end, 1320 measure, margin 60; focus 20px/14px; thumb 35px; CTA 330px.

### 4. The newsletter band is boxed — and the digest links were `#`

`.newsletter-band` rendered full-bleed (1440px) on the home page. The source's
is `<section class="newsletter wrap">`: 1320 measure, 60px auto margins, 44px
inner padding, 619/563 columns at a 50px gap. Fixed in `global.css` (base
`max-width: var(--forge-measure)` + `margin-inline: auto`; the section-page
override no longer zeroes the band's inline padding). Local measurements now
equal the source to the pixel: 1320, columns 619.141 / 562.859, gap 50,
padding 44, margin 60.

The digest items linked to `#` even after hydration: the wire feed's article
link rides on **`publisher_url`** (the design's wire shape has no
`source_url`/`url`), which the digest script did not read.
`NewsletterBand.astro` now falls back `source_url || url || publisher_url`.

### Verification

- `npm run typecheck` clean.
- Non-e2e suite: 216 files / 3,232 tests pass (incl. new
  `tests/media-endpoints.test.ts` 17 tests and `tests/media-endpoint-behaviour.test.ts`
  6 tests — executed route: transform 200, off-list 400, 404/HTML fallback,
  502, fallback:false; `wp-loader` gains `unwrapCutoutUrl`; feed-band-model
  gains the measured section shapes).
- `forge-e2e` live-feed test extended with the media endpoint: route emitted at
  `src/pages/api/v1/cutout.ts`, `astro check` 0 errors, the route answers 200
  `image/png` with the long cache + `x-media-endpoint: transform`, 400 off-list.
- Full `forge.mjs sites/nugl.json` scaffold → `astro check` 0 errors → build →
  local server: `/api/v1/shop/cutout` 200 image/png (127,721 B) from the real
  nugl.com transform; `/shop/` renders 24 plain `cdn.shopify.com` photos (0
  cutout refs); home rail has 135 items (136 `is-cutout`, 48 `is-flat`) and the
  new foot; `/section/wellness/` bands = `text[3] img[1] text[2]`, source-link
  svg 13×13; newsletter band = 1320/60/44 boxed; digest links resolve to the
  publishers after hydration.

---

## 8.46 — The same-origin API asset gate (`assets.unknown-api-asset`) and the loader warning (2026-12-26, after §8.45)

§8.45 fixed the NUGL cut-out path with `media.endpoints`. This closes the
CLASS: a forged site has no BFF, so any root-relative `/api/...` value in an
ASSET context that no generated route answers falls through the `/api/*`
commerce proxy to the CMS and 404s — silently, until a visitor reports a
broken image.

- `lib/composition.ts`: **`checkSameOriginApiAssets()`** →
  `assets.unknown-api-asset` (error). Scoped to ASSET contexts like
  `checkAssetIntegrity` (img/source/video/link-icon/meta-image/CSS `url()`/
  `srcset`; `<script>` bodies dropped because the `url()` regex is
  case-insensitive and read `new URL('/api/…')` as an asset, `<a href>` skipped,
  template literals and percent-encoded paths skipped). Allowed: declared
  `media.endpoints[].path`, declared feeds (`/api/feed/<name>`), forge-owned
  routes (`/api/health`, `/api/revalidate`, `/api/forms/submit`, `/api/preview`,
  `/api/manage/*`, `/api/gate`) and the managed `nvoos-commerce/v1` proxy
  contract (`/api/products`, `/api/auth/…`, `/api/globals/…`, …); prefixes match
  on segment boundaries. Wired into `composeReport` (reads
  `profile.media.endpoints`, `profile.feeds`, `deploy.runtime`).
- `lib/wp-loader.ts`: **`undeclaredApiImagePaths()`** + a build-time warning in
  `loadProductsApiEntries` when the products feed hands back `/api/...`
  `front`/`back`/colour images with no declared endpoint.
- `lib/scaffold.ts`: `renderContentConfig` passes the declared endpoint paths to
  `createWpLoader` as `mediaEndpoints` (absent → byte-identical).
- Skill: `SKILL.md` compose check list + a `gotchas.md` entry.
- Verified against the deployed build (pre-§8.45): `/shop/` flagged exactly
  `/api/v1/shop/cutout`; `/`, `/section/wellness/`, `/news/` clean.
  `tests/composition.test.ts` +10 cases (both directions), `tests/wp-loader.test.ts`
  `undeclaredApiImagePaths`, `tests/scaffold.test.ts` `mediaEndpoints`.
  Typecheck clean; unit suite 214 files / 3,219 tests; CI `Astro Forge` green
  (typecheck, unit, e2e exit gate, secret-scan).

---

## 9. Status — where the parity plan stands (2026-12-26, after §8.44)

**Live contract (source nugl.com vs built nodejs-1695560-6832307): 0 fails.**
18 front targets + 30 per-page targets (7 pages) checked at desktop + mobile —
0 fails, 16 advisory `parity.off-scale` warns (genuine source values, left
advisory by design). CI verify: `✓ Parity contract: every catalogued fact
matches (48 checked)`.

### The §7 order — all five are shipped

| # | Item | State |
|---|---|---|
| 1 | Layout system (measure token, `.band--full`, wire/shop backgrounds) | done (§8.1–§8.5) |
| 2 | Header (brand mark, two-line tagline, actions, topic nav) | done (§8.6–§8.9, §8.38) |
| 3 | Shopify adapter + product snapshot | done — and now the rail endpoint (§8.44) |
| 4 | Shop rail + quick view | done (§8.4, §8.44) |
| 5 | Story card actions, search/saved panels, `/shop`, `/news?topic=` | done (§8.17–§8.21) |

### Everything through §8.44

Designed home + cover carousel (§8.12), wire band (§8.11, §8.41, §8.42, §8.43),
section pages + filters (§8.22, §8.24), article template (§8.23), archive sort +
pagination (§8.23, §8.36), contributors (§8.34), footer (§8.40), 680px breakpoint
+ mobile nav (§8.37, §8.38), class-set diff + ignore list (§8.39, §8.40),
product quick-view popup (§8.44), feed band model + switcher (§8.43).

### What is NOT done yet (proposal 230 follow-ups, not parity gaps)

These are **loop/tooling** items, not visual parity — the NUGL contract is clean:

1. **Text-parity baseline** — `verify` warns "no baseline on the profile". Record
   with `analyze <url> --design --text --write <profile>`.
2. **Pixel-parity baseline** — `verify` warns "no baseline under
   verify-artifacts". Record with `--pixel-baseline`.
3. **Band parity skipped** — `design.bandParity` is false (the front page is
   hand-designed) — expected, not a gap.
4. **CI wiring of the parity contract** as a blocking step — it runs and reports
   (✓ 48 checks) but the scorecard is advisory (`::warning`, never failing).
5. **The AI editor step** (proposal §3.2) — `triageWithModel` + `--llm` exists,
   advisory only by design; no auto-proposer that applies the CSS edit.
6. Scorecard: 14/24 applicable gates pass — the missing ones are the two
   baselines above + expected skips (band parity).

### Next parity increment (if continuing)

Nothing failing. The natural next steps are **tooling**: record the text + pixel
baselines so `verify` stops warning, and make the parity contract a blocking CI
gate (it is green today). Any new visual gap should come from the
`review --loop` / `--class-diff` output, not a manual list.
