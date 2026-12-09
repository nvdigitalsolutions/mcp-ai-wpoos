# Media manifest and editorial bands

A forged site inherits a real media library: square studio mockups, size
guides, and the editorial/lifestyle photography the source paid for. The
mockups are a print proof; the lifestyle shots are a brand. This stage is the
inventory that makes the second set usable on every page, and it ships with
every scaffolded project — it is not a per-site chore.

## Two layers, deliberately separate

| Layer | File | Owner | Rebuilt? |
|---|---|---|---|
| Generated inventory | `src/content/media-manifest.json` | `media:sync` (CMS) | Yes — overwritten on every sync |
| Curated assignments | `src/content/media-assignments.json` | a human | No — never touched by sync |

Keeping them apart is the whole design. A re-sync after a batch upload must not
destroy the decision that image 3708 is the home hero; a curation edit must not
depend on a file the CMS regenerates.

### Inventory row

```json
{
  "id": 3708,
  "url": "https://cms.example.com/wp-content/uploads/2021/06/…jpg",
  "path": "2021/06/…jpg",
  "width": 1920,
  "height": 1280,
  "mime": "image/jpeg",
  "bytes": 604123,
  "alt": "",
  "title": "t-shirt-mockup-featuring-a-man-with-sunglasses…",
  "parent": 0,
  "parentTitle": "",
  "parentType": "",
  "parentCategories": [],
  "orientation": "landscape",
  "modified": "2021-06-01T10:00:00+00:00"
}
```

`parent` is the important column. A WooCommerce product's gallery carries the
1920px editorial shots beside its square mockups, so `parent` alone gives every
PDP a worn-in image with no curation.

### Assignment row

```json
{ "id": 3708, "roles": ["hero:home", "collection:feel-the-riddim"],
  "alt": "Model in a tee and sunglasses flicking through vinyl in a record store",
  "focal": "50% 30%", "credit": "", "note": "" }
```

One image may carry several roles. Roles are first-wins; `verify` fails on a
duplicate role so an index never silently picks one of two images.

## Role conventions

| Role | Consumer |
|---|---|
| `hero:home`, `hero:contact` | the page's hero image |
| `collection:<slug>` | collection hero; also the PDP fallback |
| `banner:shop`, `banner:brand` | full-bleed band |
| `band:<name>` | `EditorialBand` placement |
| `story:home` | brand-story figure |
| `editorial:<freeform>` | unused pool, keeps curated images discoverable |

`productMedia(productId)` is derived, not curated: it selects manifest rows
whose `parent` is the product id, `width >= 1200`, and `width !== height`.
That pair of tests separates the 1920px lifestyle shot from the 1000×1000
studio mockups without a filename convention.

## Bridge contract

`GET /wp-json/nvoos-forge/v1/media` — bounded to 2,000 images, cached 10 min,
invalidated on attachment save/delete and on `product_cat` term changes.

| Param | Default | Meaning |
|---|---|---|
| `per_page` | 200 | 1–500 |
| `page` | 1 | |
| `attached` | `any` | `any` / `only` / `none` (`none` is the editorial set) |
| `min_width` | 0 | filter small size-guide art |

Optional token: `Settings → Forge Bridge → Inventory token`; send
`X-Forge-Media-Token` or `Authorization: Bearer …`. The route is enabled by
default because attachment URLs, titles and alt text are already public
wherever the image renders.

`POST /wp-json/nvoos-forge/v1/media/alt` — `{ items: [{ id, alt }] }`, capped
at 200 per request, requires `upload_files`. It writes alt text only; it never
touches files. This is how a build repairs a library where nearly every image
shipped with an empty `alt`.

## CLI

The script is copied into every project as `scripts/media-manifest.mjs` and
wired to `npm run media:sync|verify|plan`.

```bash
# Pull the library (bridge first, wp/v2/media fallback)
WP_SITE_URL=https://cms.example.com npm run media:sync

# Push curated alt text back to the CMS (needs app-password basic auth)
WP_APPLICATION_USER=… WP_APPLICATION_PASSWORD=… npm run media:sync -- --write-alt

# Assert assignments: id exists, alt present, hero roles >= 1200px, no dupes
npm run media:verify

# List unassigned, unattached, >=1200px images (the next curation batch)
npm run media:plan
```

Env: `WP_SITE_URL` (or `NVOOS_CMS_URL`), `NVOOS_FORGE_MEDIA_TOKEN`,
`WP_APPLICATION_USER` / `WP_APPLICATION_PASSWORD`.

`media:sync` loads `.env` itself and probes `{origin}/wp-json/` before asking
for media. `nvoos.json.url` is the **public frontend**, not the CMS, so
without `WP_SITE_URL` the script refuses with an actionable error instead of
asking Astro for `/wp-json` and dying on the HTML 404. A `403` (route
disabled or token missing) **or** a `404` (bridge older than 0.5.0) falls back
to `wp/v2/media`; the fallback warns and leaves `parent`/`parentTitle` blank.
That is a degraded manifest, not a failed build — say so rather than silently
shipping a manifest with no product relationships.

## Accessor and component

`src/lib/media-manifest.ts`:

- `getMedia(id)` — raw row
- `imageFor(role)` — resolved image + curated alt/focal
- `imagesFor(role)` — every image for a role (`role`, `role:1`, `role:2`…)
- `productMedia(productId)` — derived lifestyle shots
- `hasRole(role)`, `manifestStats()`

`src/components/EditorialBand.astro` takes `role` plus optional
`eyebrow`/`heading`/`body`/`ctaLabel`/`ctaHref`, `layout` (`split`,
`split-reverse`, `full`) and `tone` (`dark`, `light`). **An unassigned role
renders nothing.** That is the contract that lets a site ship before curation
finishes and lets a new collection deploy without blocking on photography.

## Page patterns

- **Home**: `hero:home` replaces the studio hero; collection tiles prefer
  `collection:<slug>` over `items[0].featuredImage`; `band:home` between
  collections and recent additions; `banner:brand` wordmark above the footer.
- **Collection**: split hero (copy left, image right) using
  `collection:<slug>`; the plain dark hero remains the fallback.
- **Shop**: `banner:shop` full-bleed band above the toolbar.
- **PDP**: `productMedia(id)[0] ?? imageFor('collection:<slug>')` as a
  full-bleed lifestyle strip under "The story".
- **Contact**: `hero:contact` band above the page body.

## Verification recipe

1. `npm run media:verify` — assignments are real, described and large enough.
2. Build with the CMS origin **in the process environment**:
   ```bash
   WP_SITE_URL=https://cms.example.com ASTRO_SITE=https://example.com npm run build
   ```
   Astro's `image.domains` is read at config load from `process.env`; a value
   only in `.env` is too late and the build dies with
   `RemoteImageNotAllowed` on the first product mockup.
3. Assert the built HTML: `data-media-role="band:home"`,
   `collection-hero--media`, `/media/…?v=` paths, `width="1920"`.
4. For an SSR PDP, boot the built server and fetch one product that owns a
   lifestyle shot:
   ```js
   const entry = await import('./dist/server/entry.mjs');
   entry.startServer();
   // then fetch /products/<id>/<slug>/ and assert "pdp-lifestyle"
   ```
5. Live: plain repeat request (no `?cb=`) for `x-astro-cache: HIT`.

## Gotchas

- **`mediaUrl()` returns `/media/…`, not the CMS URL**, on a managed build.
  `SmartImage` sees a relative path, cannot hand it to `<Image>`, and renders
  a plain `<img>`. Always pass `width`/`height` from the manifest or the band
  shifts as it loads.
- **Duplicates look like two images.** Uploads arrive as `-1`, `-scaled` and
  a re-encoded sibling. Curate one; `media:plan` will keep listing the other
  until it is assigned or deleted.
- **`attached=none` is not the whole editorial set.** Template imports and
  broken product joins leave lifestyle shots attached to a page (parent `2`).
  Curate by dimensions, not only by `parent`.
- **Alt text is usually empty.** Plan for it: `verify` requires a curated alt
  for every assignment, and `sync --write-alt` fixes the CMS in batches.
- **Never let a missing role fail a build.** Consumers must render nothing.
  Only `verify` fails, and only on an assignment that exists but is wrong.
- **Re-scaffold preserves curation.** The scaffold writes the two skeleton
  JSON files only when absent; `templates/shared/src` is overwritten (it is
  library code, not site content).
- **Colour swatches are a different manifest.** `pa_color` slugs without a
  `COLOR_HEX` entry render grey — re-run `wp term list pa_color` when adding
  products (see `storefront-skin-and-variant-pdp.md`).

## Bounded inventory and recency

`/media` is bounded (`MAX_ITEMS`, 2000) and reports `truncated: true` once the
attachment table is larger. The inventory reads **newest-first**, so the cap
drops the oldest attachments rather than the image an editor uploaded today. A sync that prints `, truncated` is usable; compare
`/media?per_page=1`'s `total` with `wp post list --post_type=attachment
--post_status=inherit --format=count` before assuming the manifest is complete.
