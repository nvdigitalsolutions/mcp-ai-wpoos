# Directory + content-layer hardening (2026-12-11)

A forge that carries a directory CPT, a magazine archive, or both hits the same
class of defects. Each entry below was observed on a real forge and fixed in the
generated project; the generator/template should absorb them so the next site
does not repeat the work.

## 1. WordPress numeric category IDs are dropped by the content layer

`extractRaw()` in `src/forge/wp-loader.ts` originally mapped categories only for
WooCommerce (`entry.categories` as objects with `name`). A wp/v2 post returns
numeric IDs (`[42]`), so the mapped list was empty and `data.categories` was
`undefined` — category archives, kickers and event filters silently rendered
zero results while the build stayed green.

The collection schema also declared `categories: z.array(z.string())`, so a raw
numeric ID could never validate.

Fix, in both places:

```ts
// extractRaw
const wpCategories = Array.isArray(entry.categories)
	? entry.categories
			.map((category) =>
				category && typeof category === 'object' && 'name' in category
					? String((category as { name?: unknown }).name ?? '')
					: String(category)
			)
			.filter((category) => category.length > 0 && category !== 'undefined' && category !== 'null')
	: [];

// schema
categories: z.array(z.union([z.string(), z.number()])).optional(),

// transform
categories: Array.isArray(raw.categories) ? raw.categories.map(String) : raw.categories,
```

Archive routes compare string IDs to numeric term IDs — call `Number()` on the
projected list before `includes()`.

## 2. Relation meta must be passed through

Editorial ↔ directory relations live in WP meta, not in the projected fields:

- `_place_brands` (place → brands), `_brand_places` (brand → places)
- `_post_brands` / `_post_places` (article mentions)

Add `meta` to the collection's `fields` **and** `passthrough` (posts included).
Without it, brand pages, "Mentioned in" rails and these relations are empty.
Passthrough bypasses the loader's sanitiser, so sanitize the body again at the
consuming page.

## 3. Root `/<slug>/` namespace needs a guard

A magazine's posts and pages often share `/<slug>/`. Astro's default
`prerenderConflictBehavior: 'warn'` keeps whichever route runs first and
silently drops the other document.

- Resolve deterministically (**page first**, then post).
- Reject reserved slugs: `places`, `stories`, `brands`, `events`,
  `what-to-do`, `where-to-go`, `category`, `listings`, `search`, `posts`,
  `page`, `api`, `media`, `_astro`.
- **Throw** with the full collision list; do not warn.
- Generate one-hop redirects from the retired template URL
  (`/posts/<id>/<slug>/` → `/<slug>/`, `/posts/` → `/stories/`).
- For CPTs served at `/<base>/<slug>/`, set `canonicalPath: 'slug'` in **both**
  `nvoos.json` and the site profile; update the sitemap/redirect shape to match
  or the sitemap advertises `/base/<id>/<slug>/` 404s.

## 4. Place normaliser traps

- `_place_featured` is a top-level meta key, not a member of `_place_details`.
  Read it explicitly (`details.featured ?? … ?? meta._place_featured`) or
  featured badges, the featured rail and the indexability tier silently fail.
- `_place_timezone` must win over the profile's single default zone. A directory
  spanning multiple zones otherwise shows a confidently wrong "Open now".
- A numeric rating of `0` with `reviewsCount === 0` is not a rating. Gate the
  `Rating` component, the criteria breakdown and `aggregateRating` on
  `reviewsCount > 0`; do not render "0.0".
- When `gallery.length === 1`, the image is already the hero — hide the gallery
  rail rather than repeating it.
- Logos used as heroes need `object-fit: contain` on a dark surface; `cover`
  crops the wordmark.
- Empty gallery: render a monogram tile (first letter) — never an empty box.
  White/transparent logos also need a **dark** media background, or they vanish
  on bone/smoke.

## 5. Media pipeline — `astro build` empties `dist`

- The media localiser writes `dist/media`; `astro build` clears `dist` first.
  Re-run the localiser **after the final build**, before postbuild/pagefind and
  before the mirror push. A deploy from a bare build hotlinks the CMS.
- The localiser cache key includes the origin host. A cache warmed for
  `https://cms.example.com` misses a build with
  `WP_SITE_URL=http://127.0.0.1:8097`; expect a full re-download.
- On a slow Windows host, per-image WebP conversion and intrinsic-size probing
  dominate. The localiser supports opt-outs (added 2026-12-11):

  ```bash
  NVOOS_FORGE_MEDIA_REENCODE=0 NVOOS_FORGE_MEDIA_INTRINSIC=0 \
    node scripts/localize-media.mjs && node scripts/postbuild.mjs
  ```

  The flags keep the original bytes and skip width/height; re-enable them on a
  faster host.
- A 4xx asset is replaced with `media/unavailable.svg` — correct for a retired
  CMS, but if the CMS still has the file and only the local export omitted size
  variants, regenerate first:

  ```bash
  wp media regenerate --only-missing --yes --skip-plugins --skip-themes
  ```

  The `wordpress:cli` image ignores the web container's `php.ini`; pass the
  limit through PHP itself:

  ```bash
  docker compose run --rm --entrypoint php wpcli \
    -d memory_limit=1024M /usr/local/bin/wp media regenerate \
    --only-missing --yes --skip-plugins --skip-themes
  ```

- After the pass: `find dist/media -type f | wc -l` must be non-zero, and the
  only remaining CMS-origin references in `dist` should be social metadata
  (`og:image` / `twitter:image`), never body `<img>` media.

## 6. Chrome, fonts and components

- `chrome.generated.ts` may export `undefined` when the source has no usable
  header. Merge a hand-written `site-chrome.ts` over the generated facts in
  `Base.astro` (`const chrome = { ...(generatedChrome ?? {}), ...siteChrome }`);
  never edit the generated file.
- Astro Fonts API: register the family in `astro.config.mjs`, make sure
  `font-providers.ts` allows it (Fraunces was missing from the allowlist), and
  render `<Font cssVariable="--nv-font-…" preload />` in Base. The
  `--nv-font-*` variables are the family values the design tokens consume.
- Any component using `.place-shell` or `Breadcrumbs` must import
  `places.css`; otherwise the breadcrumb `ol` shows numbers and the shell loses
  its layout.
- WP excerpts arrive as HTML fragments, and the loader now normalises
  `excerpt` to plain text because every consumer is a text sink. A projection
  only needs its own strip when it bypasses the loader or wants a different
  truncation (`plainStory`, `toMention`).
- Native `<dialog>`: resetting `margin` pins it top-left. Use
  `.dialog[open] { position: fixed; inset: 0; display: grid; place-items: center; }`
  and/or fix the panel at `top: 50%; left: 50%; transform: translate(-50%, -50%)`.
  If you override `display`, also add `.dialog:not([open]) { display: none; }`.

## 7. Validation order

- `astro check` runs a full content sync; it **stalls**, not fails, when the CMS
  is unresponsive. Restart the local WP container first.
- Run the build in its own shell invocation. A long `npx astro build` chained
  after inline patch commands can be orphaned or killed in some terminals;
  verify `tail build.log` ends with `Complete!` before running postbuild.
- Gate on: page count, category/event routes present, `_redirects` row count,
  sitemap counts, and a green `astro check`.
