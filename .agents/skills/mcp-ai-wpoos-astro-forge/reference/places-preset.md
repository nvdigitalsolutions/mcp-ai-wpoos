# Places preset, migration feed and site profile (2026-12-02)

The forge preset registry is eight names — `blog`, `storefront`, `portfolio`,
`landing`, `docs`, `eca`, `places`, `minimal` (`PRESET_NAMES` in
`lib/presets.ts`). `places` was added with the Pro Places toolkit (#8610); this
file keeps its surface out of the near-limit `SKILL.md`.

## Detection precedence

`suggestPreset()` inspects `site_analyze`'s collections:

1. `eca` — REST base ends `/mcp_ai_eca`, or slug is `eca`.
2. `places` — REST base ends `/mcp_ai_place`, or slug is `place`/`places`.
3. `storefront` — WooCommerce, or any `kind: 'product'` collection.
4. `portfolio` — slug matches `portfolio|projects?|case-stud…|work`.
5. `blog` — default.

An ECA or places catalogue outranks commerce deliberately (a school that also
sells is still an ECA site; a guide that sells gift cards is still a
directory). `landing` and `docs` are explicit-only: shape is operator intent
and the probe cannot see intent.

## Profile and generated files

- Template `blog`, render `static`, surfaces `search + sitemap` (no feed).
- Adds the Places collection from the `mcp_ai_place` CPT: `slug: places`,
  `basePath: /places`, `canonicalPath: 'slug'` (an id alias would publish a
  second indexable copy).
- `lib/places.ts` — `ForgePlaces` config type, `PLACES_DEFAULTS`, and
  normalisation.
- `lib/places-scaffold.ts` — writes `src/lib/places.generated.ts` (base paths,
  country, time zone, currency, schema types, partner ids) and names the vendored
  `src/forge/places.ts` (`nvoos-places/v1`). The generated taxonomy reader
  resolves the three facet taxonomies' ID arrays to names once per build.
- `lib/places-ui.ts` — plain-Astro catalogue: index, landings
  (`/what-to-do/<category>/`, `/where-to-go/<location>/`), detail pages, the
  related rail, a static catalogue map and the review block. Server-rendered;
  the inline script only hides/reorders cards for a typed query, a rating band,
  a price level, Open now or a sort mode. One JSON-LD `@graph` (most specific
  LocalBusiness subtype + BreadcrumbList). Partner links stay separate groups —
  Tripadvisor reviews, Booking.com booking, Uber Eats ordering — each with its
  own `rel` and disclosure. A static build never embeds partner content. The
  generated `places-site.ts` forwards `date_gmt`, `modified_gmt` and `link`
  from the collection so “Newest” sorting and the “Listing updated” line are
  real; dropping them silently fell back to title order.

### Discovery parity (2026-12-05)

The catalogue now carries the controls a travel directory is judged on, all as
progressive enhancement over the server-rendered list (no faceted query URLs to
noindex):

- **Home** — a GET search form to the catalogue (`?q=` is hydrated by the
  catalogue script), trust stats (places / categories / areas) and a **Top
  rated** rail beside Featured and Latest.
- **Catalogue** — `data-place-sort` (Featured · Top rated · Newest · A–Z ·
  Price), rating radios (`data-place-rating`, 4.5+/4.0+/3.5+) and price
  checkboxes (`data-place-price`), a live count, and a Clear-filters control.
  Cards carry `data-rating`, `data-price`, `data-featured`, `data-name`,
  `data-latest` and the existing `data-search` haystack. The toolbar is hidden
  in `<noscript>` because it is inert without JS.
- **Cards** — qualitative bands via `placeRatingLabel()` (Exceptional /
  Excellent / Very good / Average / Poor / Terrible), price level, top three
  amenity chips, and a **Verified** badge from `claim.approved`.
- **Detail** — primary action row (booking link when configured, else website;
  Call; Directions), a date/occupancy Booking.com search form for lodging
  records, `place-criteria` breakdown bars from `details.criteria`
  (scale inferred 5/10/100), “Listing updated” from `modified`, `og:image` from
  the hero, `hasMap` in JSON-LD, a sticky aside on desktop and a fixed
  Call/Directions/Website bar under 768px.
- **Landings** get an `ItemList` + `BreadcrumbList` `@graph` via
  `placeItemListLd()`; the main catalogue and pagination get breadcrumb trails.
- **Verify:** a Places profile is a *greenfield* forge — it has no `design`
  block, so it has no design-parity baseline. `forge verify --minimal` (the
  fleet workflow's blocking step) runs the browser-free SEO-head and tracking
  gates and warns that language, token, band and geometry parity were skipped;
  it must not fail on the missing block. A site that SHOULD be a rebuild still
  needs `forge analyze <url> --design --write <profile>`.

### Open now and shareable state (2026-12-05)

An “Open now” badge is only credible when the site knows the listing's clock.
The profile therefore declares an IANA zone:

```json
{ "places": { "timezone": "America/New_York" } }
```

- **No zone, no signal.** Without `places.timezone`, `placeOpenState()` returns
  `unknown` and the badge, detail status and filter are omitted. The build
  machine's local clock is never used as a fallback; `placesScaffoldWarnings()`
  warns so the omission is a decision, not a surprise. The same warning covers
  an invalid zone name (it throws inside `Intl.DateTimeFormat` → `unknown`).
- **The contract.** `placeOpenState(hours, date, timeZone)` returns
  `{ state: 'open' | 'closed' | 'unknown', closesAt, opensAt, opensInDays }`.
  It handles:
  - a normal window (`09:00–22:00`);
  - an overnight window (`20:00–02:00`) — a session that began yesterday and is
    still running wins before today's entry is read;
  - `24 hours` / `00:00–00:00` (`closesAt: null`, rendered “Open 24 hours”);
  - a closed day (`closed: true` is a fact; a missing day or an unreadable
    entry is `unknown`, never `closed`).
- **Static build, live truth.** Every card renders `data-open`, `data-hours`
  and `data-tz`; every detail page renders a `data-place-open-status` line. The
  build-time state is the no-JS fallback. `src/scripts/place-open.js` is emitted
  once and imported by the card and detail components; Astro bundles a shared
  module once per page, so a 20-card grid ships one copy. It recomputes both
  surfaces on load in the listing's zone.
- **`data-hours` wire shape.** Seven comma-separated slots in
  `PLACES_DAY_ORDER` (Mon→Sun), each `closed`, `HH:MM-HH:MM`, or empty for “no
  usable times”. `encodePlaceHours()` produces it; the client parser and the
  client algorithm must be changed together with `placeOpenState()` (they are
  regression-pinned by scaffold assertions).
- **Detail wording.** `placeOpenSummary()` turns the state into “Open now ·
  Closes 22:00”, “Open now · Open 24 hours”, “Closed · Opens 09:00”, “Closed ·
  Opens tomorrow 20:00” or “Closed · Opens in 2 days 09:00”. The client refresh
  produces the same strings; both are regression-pinned.
- **Shareable facets.** The catalogue hydrates and persists
  `?q=&sort=&rating=&price=&open=` through `history.replaceState` — never
  `pushState`. A filtered view can be sent to a friend, but no facet
  combination becomes a crawlable URL; the canonical/indexable surface stays
  the server-rendered page.
- **Ordering.** The catalogue initialises on `DOMContentLoaded`, because the
  card's bundled module runs after parsing but before that event. The Open-now
  filter therefore reads the refreshed `data-open`, not the build-time value.

### Booking availability handoff (2026-12-05)

A static build cannot read Booking.com rates or availability without a partner
API credential, so the preset does not pretend to. For lodging records
(`LodgingBusiness`) that already carry a Booking.com property link or hotel id,
`PlaceAvailability.astro` adds a **plain GET form**:

- `action="https://www.booking.com/searchresults.html"`, `target="_blank"` —
  it works with no JavaScript.
- Visible `checkin`, `checkout`, `group_adults`, `no_rooms`.
- Hidden `ss` (the provider link's search term, else the place title) and the
  provider link's `aid`, `label`, `selected_currency`, `lang`, so the search is
  attributed exactly like the CTA.
- “Search opens on Booking.com in a new tab”, plus the commission disclosure
  only when the link is `sponsored`.
- `src/scripts/place-open.js` primes `min` on both date fields (today, and
  check-in + 1) and keeps checkout after check-in. Without JS the form still
  submits; Booking.com validates the dates.

No API, no live rates, no fabricated availability. The component renders
nothing for non-lodging records, and the detail page only renders it when the
provider produced a booking link.

### Review distribution and submission (2026-12-05)

The detail page can show a **rating breakdown** and a **review form**, both
strictly data/config driven:

- `_place_review_distribution` (or `details.reviewDistribution` /
  `details.ratingDistribution`) must be an object keyed `1`–`5`, e.g.
  `{ "5": 12, "4": 3, "3": 1, "2": 0, "1": 1 }`. Arrays are rejected: no
  documented direction exists, and guessing would invert the graph.
  `normalizeReviewDistribution()` keeps valid integer counts and drops other
  keys; `placeReviewBars()` produces 5→1 rows with percentages.
  `PlaceReviews.astro` renders the bars only when the sum is > 0, with the
  count in an `aria-label` and the visual bar `aria-hidden`. No JSON-LD change:
  Google review-snippet rules still apply (the aggregate rating is the site's
  own).
- The form is **opt-in** via `places.reviews.formId`. It posts to the site's
  existing forms bridge (`forms.delivery: direct` → `/api/forms/submit`, else
  `<forms.endpoint>/forms/submit`), reuses the manifest's Turnstile site key
  when present, and renders nothing when no endpoint is reachable. Fields:
  `form`, `place_id`, `place_slug`, `place_name`, `rating`, `author_name`,
  `author_email`, `title`, `body`, `consent`, plus the honeypot, timestamp and
  `_redirect` the bridge expects. The native POST is the no-JS floor; the
  places client sends the same JSON envelope as the contact form for an inline
  confirmation. The preset stores nothing — the operator moderates.
- `places.reviews.policyUrl` links the consent checkbox to the review policy.
  The WordPress side still needs a form with the configured id (for example
  `places-review`); without it the bridge answers `nvoos_forge_form_not_found`.
  When Turnstile is configured, the widget loads `challenges.cloudflare.com` —
  a site CSP must allow it in `script-src` and `frame-src`.

```json
{ "places": { "reviews": { "formId": "places-review", "policyUrl": "/privacy/" } } }
```

- **Delivery without a WordPress form.** `forms.delivery: direct` on the
  managed runtime with a `forms.mail` block sends the review through the
  site's direct endpoint; no JetFormBuilder/Elementor form is needed. Bridge
  delivery still needs the configured form id.
- **Supplying the distribution.** `create_place`, `update_place` and
  `import_places` accept `review_distribution` (an object keyed 1–5); the Pro
  helper sanitises it into `_place_review_distribution`. `migrate-places.mjs`
  preserves a legacy `rating_distribution` object/JSON string, so an export
  that carries a breakdown flows into the feed and then into the graph.

### Static catalogue map (2026-12-05)

> **Fallback, not the default (2026-12-11).** The collapsed tile grid remains
> the no-JS/LCP fallback. For a directory where location is a primary browse
> axis, use the interactive atlas pattern below: open by default, list-first,
> MapLibre + self-hosted PMTiles, with this static map as the fallback.

`PlaceMap.astro` adds a collapsed “Map of these places” to the catalogue,
rendered only when at least one record has coordinates. It is dependency-free:

- `placeMapView()` projects the records with Web Mercator into a 4×2 tile grid,
  picks the highest zoom that fits the bounding box in 80% of the viewport, and
  returns percentage positions for tiles and markers.
- Tiles are plain `<img loading="lazy">` requests; markers are links to the
  place pages. The `<details>` keeps the network cost at zero until opened.
- Default tiles are OpenStreetMap's public tiles with the required
  “© OpenStreetMap contributors” attribution. For production traffic, set
  `places.mapTileUrl` (`{z}`, `{x}`, `{y}`, optional `{s}`) to your own tile
  server (or a keyed provider) and `places.mapAttribution` /
  `places.mapAttributionUrl` to that provider's required text/link; the
  scaffold warns when custom tiles have no attribution.
- “Open in OpenStreetMap” links the same viewport. No pan/zoom, no API key, no
  third-party script — the map survives a no-JS visitor and a static deploy.
- If the site sets a Content-Security-Policy, allow the tile host in
  `img-src`. The map makes no `fetch` calls, so no `connect-src` entry is
  needed for tiles.

**Interaction and full-catalogue filters (2026-12-11)**

- **`hidden` must win.** A stage rule such as
  `.atlas__stage > .atlas__canvas { display: block }` overrides the UA
  `[hidden] { display: none }`. The wrapper then paints as an inert layer over
  the poster and eats every pointer event until the map hydrates; on a failed
  start it never recovers. Add
  `.atlas__poster[hidden], .atlas__canvas[hidden] { display: none !important }`
  and let the poster stay visible until the map's `load`.
- **Progressive handoff.** While the map module/worker loads, keep the canvas
  `visibility: hidden` and `pointer-events: none`; show it only on `load`.
- **Start on intent, not idle alone.** Observe the stage with an
  `IntersectionObserver` (~240 px margin), start on `pointerdown`/`focusin`,
  and keep an idle fallback. A background tab or a busy page otherwise leaves
  a dead poster.
- **Controls must start the map.** Route zoom/reset/region/near through a
  `withMap(action)` helper that starts MapLibre and then runs the action. On a
  start failure, restore the poster, disable the controls and offer a retry.
- **Copy the worker as `.js`.** Static hosts are more reliable about a
  JavaScript MIME for `.js` than `.mjs`; point `setWorkerUrl()` at the copy.
- **Full-catalogue filters on a static site.** Ship an inert `<template>` of
  every record in the view (bounded directories: tens to low hundreds), clone
  matches into a results grid, hide the paginated slice and pager while
  filtering, and apply the same predicate to the GeoJSON source. Read/write
  `q`, `category`, `location`, `rating`, `price`, `open`, `sort` in the query
  string; hide a `[hidden]` grid/pager with `display:none !important`.
- **Camera follows results.** Fit bounds to the filtered features (debounced,
  reduced-motion aware) and restore the directory bounds when cleared. Exclude
  `sort` from the signature so reordering does not move the camera.
- **Use the source site's vocabulary.** If the original directory had a
  Find/Near band or a select pair, mirror that wording and placement; it is
  the interaction users already know.
- **Probe the failure, not just the success.** Assert
  `document.elementFromPoint()` at the stage centre before hydration, a real
  drag and a zoom click, then a category/location filter that changes both the
  map count and the result count.
### Interactive atlas (2026-12-11)

The static grid is a fallback, not the default when location is the primary
browse axis. The atlas pattern below is the generic contract; keep site
palettes, copy and region names in the site profile/project.

**Layout**

- Default-open split view on the catalogue: map pane + paginated list. The map
  shows every record matching the view, **not** just the current page slice.
- The list is the source of truth: search, filters, counts, pagination and
  actions work without the map.
- Hover/focus a card highlights its pin; selecting a pin opens a popover and
  highlights the card. Do not navigate on pin click.
- Mobile: map + a button-driven bottom sheet. Drag is an enhancement, never
  the only way to open the list.
- Replace a crowded vertical filter sidebar beside the map with a horizontal
  filter bar + drawer/dialog.

**Renderer and data**

- MapLibre GL JS + PMTiles, self-hosted; no API key, no third-party runtime.
  MapLibre's GeoJSON source clusters natively (`cluster`, `clusterRadius`,
  `clusterMaxZoom`, `clusterMinPoints`).
- Emit `/places-map.geojson` from the same build-time records. Public business
  facts only; no email, claim contact details, reviewer identity, editorial
  body or internal meta. `id` = slug; use `promoteId: "slug"`.
- Audit coordinates against the profile's service regions. A record outside
  its region is list-only until corrected; never place a missing coordinate at
  0,0.
- Keep open state out of the cached GeoJSON. Compute it from compact hours +
  timezone with the same client helper the cards use.

**Static plate and performance**

- Render a server-side SVG plate (or a static poster) with the pins; the list
  is the full index. Featured pins may be links; do not make every pin a tab
  stop.
- The plate is the LCP; hydrate MapLibre after `load` + idle or on first
  intent. Do not preload the map chunk above the fold.
- Respect `prefers-reduced-motion` and `navigator.connection.saveData`.
- Fall back to the plate + list when WebGL, the worker or the tile archive
  fails.

**Accessibility**

- Map container = labelled region; never `role="application"`.
- Visible zoom/reset controls and keyboard pan; 44x44 touch targets (24x24
  minimum); a visible focus ring; the popover is a non-modal dialog with
  Escape and focus return.
- Encode category by icon + label + colour, never colour alone.
- Announce result and map counts in a polite live region.

**CSP and bundling**

- MapLibre requires `worker-src 'self'` and `img-src data: blob: 'self'`.
  Serve the worker same-origin with `setWorkerUrl()`; add `blob:` only if the
  worker is a blob URL.
- Add the tile host to `connect-src`; the style, glyphs and GeoJSON are
  same-origin.
- MapLibre GL JS v6 is ESM-only; with Astro/Vite add
  `vite.ssr.noExternal: ['maplibre-gl']` if the build resolves the CJS entry.
- Test a new policy in `Content-Security-Policy-Report-Only` first.

**PMTiles hosting**

- Extract the region with `pmtiles extract --region=... --maxzoom=14`; each
  extra zoom level roughly doubles the file. Merge disjoint extracts and run
  `pmtiles verify`.
- Host on a Range-capable static origin (S3/R2/CDN). Version the file; do not
  put a large archive in the mirror branch.
- Required: `Content-Type: application/vnd.pmtiles`, `Accept-Ranges: bytes`,
  CORS for the site origin, a long cache, and **no gzip**.
- Verify a range request (expect `206`, `Content-Range`, `Accept-Ranges`) and
  an `Origin` request (expect `Access-Control-Allow-Origin`).
- Keep “© OpenStreetMap contributors” and the provider attribution visible.

**Package gate**

- `maplibre-gl` — PASS at 6.22.0 (BSD-3-Clause, ~12M downloads/week).
- `pmtiles` — REVIEW at 4.5.0 (BSD-3-Clause; npm metadata has no repository
  link or provenance). Pin the exact version, verify the tarball, and record
  the review.
- `@protomaps/basemaps` — REVIEW (no provenance); not required for a small
  hand-authored style.

**Profile shape (proposed; not yet emitted by the template)**

```json
"places": {
  "map": {
    "enabled": true,
    "provider": "pmtiles",
    "tilesUrl": "https://tiles.example.com/site-2026-12.pmtiles",
    "styleUrl": "/maps/atlas-light.json",
    "darkStyleUrl": "/maps/atlas-dark.json",
    "glyphsUrl": "/maps/fonts/{fontstack}/{range}.pbf",
    "attribution": "© OpenStreetMap contributors · Protomaps",
    "regions": ["region-a", "region-b"],
    "maxzoom": 14
  }
}
```

Until the template emits this block, a project can carry it in its own
`places.generated.ts`/component and keep the profile note in sync. The
scaffold now warns when a non-local profile leaves the default OSM tiles in
place; treat that warning as a launch blocker for a commercial directory.

**Validation**

- `grep -R "tile.openstreetmap.org" dist` must be empty for a production build
  that is not intentionally using OSM in development.
- axe: 0 critical/serious; keyboard-only journey; 320 px/200% zoom; no-JS plate
  + list; Lighthouse LCP/CLS/INP budgets; the atlas chunk is excluded from the
  initial JS budget.

**Build and probe gotchas**

- A loopback WordPress source can take >15s on its first REST response. Set
  `WP_FETCH_TIMEOUT_MS=120000` for local builds; the default `WpClient` cap
  aborts content sync before rendering starts.
- Astro on Windows can exit `127` mid-render with no stack trace. Treat that
  as an intermittent renderer failure: retry once, and confirm the final page
  count before post-processing. A partial `dist/` is not deployable.
- Run the full post-build chain (`repair -> localize -> fallback -> postbuild
  -> pagefind`) after a successful render; the Astro output alone still has
  CMS media URLs and no search index.
- MapLibre GL JS v6 no longer exposes a GeoJSON source's raw `_data`. For a
  probe, count `source.serialize().data.features` or read the rendered count
  live region; do not make `_data` a pass condition.
- Scope sub-atlases with `data-slugs` (detail place + nearby, brand stockists)
  and assert the scoped count, not just that a canvas exists. A brand atlas
  below the minimum-stockist threshold is intentionally absent.
- When an age gate is present, assert `dialog[data-age-gate]` is closed. A
  generic `dialog[open]` check matches consent/other dialogs and produces a
  false failure.

## Partner links

In the forge, `places.providers` is the only partner surface — a place record
carries URLs, never ids.

| Provider | Keys | Link |
|---|---|---|
| Tripadvisor | `partnerId`, `trackingUrl` | Network tracking URL wins (destination in `u=`), else `m=<partnerId>`, else the plain listing URL. |
| Booking.com | `affiliateId`, `label`, `currency`, `language` | `aid`, `label`, `selected_currency` and `lang` merge into the property URL; a bare id becomes a search URL. |
| Uber Eats | `trackingUrl`, `affiliateId`, `affiliateParam` | Network tracking URL wins; a bare id is appended only when `affiliateParam` is named; otherwise the store link is plain. |

Rules the builders enforce:

- A tracking URL that is not an absolute `http(s)` URL is ignored (id-or-plain
  fallback), so a typo cannot replace a working destination with a dead link.
- `rel` and the disclosure describe what the link actually does. Booking is
  monetised only with an `affiliateId`; Tripadvisor with a partner id or a
  network tracking URL; Uber Eats only with a network tracking URL — a bare
  id/param pair is analytics-only and stays editorial.
- Monetised: `rel="sponsored nofollow noopener"` plus a visible disclosure.
  Otherwise `rel="nofollow noopener"` and no disclosure (Tripadvisor's plain
  attribution keeps `rel="noopener"`).
- Tripadvisor links are grouped separately from Booking.com and Uber Eats
  CTAs; a static build never embeds licensed Tripadvisor content.
- Programme facts (what to apply for, market availability, commission scope)
  belong in `sites/<name>/PARTNERS.md`, not in this reference.

## Directory Engine migration

`scripts/migrate-places.mjs` turns a Directory Engine (`myjamaica` / `et_*`)
place export into the toolkit's `import_places` feed, a redirect map and a term
manifest:

```sh
node scripts/migrate-places.mjs \
  --in export.json \
  --out sites/<name>.places.json \
  --redirects sites/<name>.redirects.json \
  --terms-in terms.json --terms sites/<name>.terms.json \
  --origin https://example.com --base /places --legacy-base /attraction
```

Facts only — **descriptions are never carried** (the rewritten copy is
editorial work; `details.legacy_content_chars` keeps the old length for
triage), images and review bodies are dropped, and `serve_day` is dropped
because its day-index base is undocumented (the operator confirms days in the
admin). `hours_text` is emitted only when both a time pair exists.

## Reference migration: jamaicas.best

`sites/jamaicasbest.json` is the forge profile; the feed files are
`jamaicasbest.places.json` (123 places), `.redirects.json` (301
`/attraction/<slug>/` → `/places/<slug>/`), `.terms.json` (9 categories, 6
locations) and `.migration.md` (source facts + import steps). Import:

```sh
wp mcp place import sites/jamaicasbest.places.json --format=json --dry-run
wp mcp place import sites/jamaicasbest.places.json --format=json
wp post list --post_type=mcp_ai_place --post_status=publish --format=count   # 123
```

The profile keeps the toolkit prefixes (`/places`, `/what-to-do`,
`/where-to-go`), maps the nine legacy category slugs to schema.org types, and
leaves partner ids blank until affiliate programmes are approved. It also
declares `"timezone": "America/Jamaica"`: the Open-now badge and filter read
that zone, and the forge never substitutes the build server's clock.

## Home band vocabulary (Proposal 013)

A directory home is a sequence of **compositions**, not one card component
repeated. The failure mode is measurable: when two bands share a list class
(`.story-grid`, a chip row, a place grid), the page reads as a template, and a
screenshot review cannot tell the bands apart. Give every band its own root
class and its own layout idea:

| Band | Layout idea | Media |
|---|---|---|
| Masthead | copy + search + stats beside a 4:5 story cover | cover = the page's only `priority` image; caption **below** the photo |
| Atlas | unchanged interactive split view | none (map) |
| Picks rail | one editorial lead + three compact rows | photo-first |
| The Week | wide lead + two secondaries + text brief | photos |
| Explore | areas as image tiles, categories as type | tiles may be plates |
| Index | numbered, typographic archive rows | none |
| Brands | bordered logo grid | logos |

Rules that survive a content audit:

1. **Photographs outrank logos.** Listings usually carry a brand logo as their
   only gallery image. Rank a record with a non-logo image above one with a
   logo only, and above one with no image. A filename heuristic
   (`/logo|icon|avatar|badge|favicon/i` on the basename) is coarse but effective
   and needs no dimension metadata; keep it in one helper.
2. **A missing image is a designed plate, not an empty frame.** A tinted, ruled
   tile keyed to the slug beats a blank box or a giant letter that repeats the
   adjacent title. Plates cost no request and never expose a dead URL.
3. **Reject the media pipeline's placeholder.** If dead source URLs are
   rewritten to `/media/unavailable.svg`, treat that as "no image" and fall
   back to a plate; otherwise the placeholder wins the marquee slot.
4. **One `priority` image per page.** A home can carry 20+ images; exactly one
   is eager + `fetchpriority="high"` (the masthead cover). Give every slot an
   `aspect-ratio` and keep `width`/`height` so the band cannot shift.
5. **De-duplicate across bands.** The cover story must not reappear in the
   spread, and the spread must not reappear in the index. Carry a `Set` of used
   slugs through the page render.
6. **Probe the composition, not the vibe.** Assert: one `h1`; every band root
   present with a heading; zero reuse of the old list classes; ≥14 images; one
   eager/priority image; every `<img>` has dimensions; zero overflow at 390 and
   1440; zero console errors.

Selection helpers stay pure and site-local (`home-editorial.ts`): usable-image
guard, photo ranking, area lookup, plate tone, kicker/date decoration. The page
template never picks an image inline.

## Tests

`tests/places.test.ts` (types/defaults/normalisation),
`tests/places-scaffold.test.ts` (generated config + taxonomy reader + map
tile warnings),
`tests/places-migration.test.ts` (feed/redirect/term conversion), and
`tests/presets-catalogue.test.ts` / `presets.test.ts` (eight-name catalogue,
detection precedence).
