# Forged storefront skin + variant-matrix PDP

Read this when a forged site needs more than the scaffold's default product
page: an editorial home/shop/collection skin, or a PDP for a variable product
with dozens of colour × size combinations.

This is the **hand-patched frontend** track. Once a frontend has been shaped by
hand, do not run `forge --overwrite` on it — re-scaffold elsewhere when the
generator changes, then port the diff. The checked-in frontend repo is the
deploy source.

## 1. Storefront routes are full-bleed; CMS pages keep the measure

The scaffold's `.site-main` carries a reading measure and side padding. A
storefront hero, collection head and PDP belong edge-to-edge, and their bands
already carry their own `5vw` gutters. Release the measure only on storefront
routes, keyed by each route's own landmark:

```css
.site-main:has(.home-hero),
.site-main:has(.page-head),
.site-main:has(.collection-hero),
.site-main:has(.pdp) {
	max-width: none;
	padding: 0;
}
```

Scoping with `:has()` leaves CMS pages (`article.post`) inside the readable
measure. Do not add a global `site-main { max-width: none }` — that breaks
long-form pages.

Load the storefront layer **after** `global.css` and `elements.generated.css`,
so a measured element box does not out-rank the skin.

## 2. Variant data model

Normalise the Woo variation payload once, then derive everything from it:

```ts
export interface StoreVariant {
	id: number;
	price?: string;
	regularPrice?: string;
	salePrice?: string;
	stock?: number | null;
	stockStatus?: string;
	image?: string;
	attributes: Array<{ name: string; value: string }>;
}

variantColor(variant)   // /colou?r/i
variantSize(variant)    // /size/i
variantInStock(variant) // instock | onbackorder, else stock > 0
variantPrice(variant)   // salePrice ?? price
variantCompareAt(variant) // regularPrice only when on sale
```

- Sort colours for display; sort sizes with an explicit rank (`XXS … 5XL`), not
  string order (`2XL` sorts before `L` lexically).
- Map colour slugs to swatch hexes with a neutral fallback. Never assume the
  source's slug vocabulary matches the current product.
- Build `color → sizes[] → { id, price, compareAt, status, available }` once.
  The client script and the server render must read the same structure.

## 3. Default selection: do not use `variants[0]`

Woo's variation order is arbitrary. `variants.find(inStock)` commonly lands on
2XL, which shows the wrong price and a poor first impression. Default to the
first stocked colour and a mid size:

```ts
const defaultColor =
	colorLabels.find((label) => colorAvailable(label)) ?? colorLabels[0] ?? '';
const preferredSize =
	sizeLabels.includes('M') && sizeAvailable(defaultColor, 'M')
		? 'M'
		: sizeLabels.find((label) => sizeAvailable(defaultColor, label)) ??
		  sizeLabels[0] ??
		  '';
const defaultVariant =
	variantFor(defaultColor, preferredSize) ??
	variants.find(variantInStock) ??
	variants[0];
```

If the product has no colour axis, run the same logic with an empty colour
label; `variantFor('', size)` must work.

## 4. PDP markup + progressive enhancement

Server-render the full default state, then embed the variant map as inert JSON:

```astro
<script type="application/json" data-pdp-data set:html={JSON.stringify(pdpData)} />
```

`pdpData` is `{ currency, defaultColor, defaultSize, hasColors, hasSizes,
colors: [{ label, hex, image, available, sizes: [{ label, id, price,
compareAt, status, available }] }] }`.

Interactive rules (one `render()` called on every state change):

- Swatch thumbnails and colour buttons set `aria-pressed`; colours with no
  stock are `disabled`.
- The gallery image swaps to the chosen colour's image and removes `srcset` /
  `sizes` (the variants are different files).
- Size buttons are disabled when that colour/size combination is unavailable.
  When the chosen colour changes, snap `size` to an available option rather
  than leaving a disabled button pressed.
- Price and compare-at update from the chosen variant; hide compare-at when it
  is absent or not greater than the price.
- Stock text switches between in stock / on backorder / out of stock.
- The hidden `variation_id` and the add button follow availability.
- Reset ("Clear") returns to the same defaults the server chose.

Keep a **no-JS path**: the form is a plain GET to Woo's cart with
`add-to-cart=<product>&variation_id=<variant>&quantity=<n>`. Preselect a
purchasable variant server-side; a shared link to a sold-out combination must
fall back, not submit a variant Woo will reject.

A `<dialog>` size guide needs `showModal()` plus a close button and a
click-on-backdrop close. Do not ship a guide that only works with JS if the
size matrix itself is JS-driven — the fallback still needs a route to sizing.

## 5. CSS traps that cost a mobile viewport

- **A horizontal thumbnail scroller sets the grid track's min-content width.**
  Fourteen 66px thumbs plus gaps produced a 1028px min-content track; the PDP
  then overflowed a 390px viewport and rendered in a narrow column. Use
  `grid-template-columns: minmax(0, 1fr)` on the mobile PDP and `min-width: 0`
  on both grid items. Verify `document.body.scrollWidth === innerWidth`.
- **A fixed promo bar is a real layout cost.** A two-row bar plus button can
  eat ~96px of a phone viewport. Keep it one row (~44px) with a compact
  dismiss control; add matching `body { padding-bottom }`.
- **Three header icons plus a boxed logo and a menu do not fit a phone.**
  Hide the account/search links at the mobile breakpoint (they are in the
  footer/menu) and keep cart + menu.
- **Swatch size is a responsive decision.** 14 × 34px + gaps overflowed a
  540px column into a 12 + 2 wrap; 30px + 7px gaps fits one desktop row and
  wraps evenly on mobile.
- **Do not fix a source crop in CSS.** Product mockups often cut the model's
  head at the frame edge; `object-fit: contain` is correct — the source asset
  is the crop.

## 6. SSR PDP route

Keep the scaffold's fetch/auth/canonical/SEO/cache logic intact and replace
only the presentation around it:

- Keep the runtime WC credentials env (`WP_WC_CONSUMER_KEY` /
  `WP_WC_CONSUMER_SECRET`); a static build-only server start 404s the SSR PDP.
- Keep the canonical-slug 301, cache tags and SEO sidecar merge.
- Fetch variants with the scaffold's paginated `fetchProductVariants`
  helper; a variable product with no variants should render "temporarily
  unavailable", never a form Woo will reject.
- Keep `ProductGroup` JSON-LD + breadcrumbs; the visual redesign must not
  drop structured data.
- **Related products**: try `getCollection('products')` first (it is available
  in an SSR route in the scaffold), then fall back to one `wc/v3/products`
  list read. Same collection first, then newest catalogue items, always four.
  Wrap the whole recommendation in try/catch — a PDP must never 500 over
  recommendations.
- wc/v3 list rows carry `images[0].src` and `categories[].name`; map them to
  the card shape rather than reusing a single-product parser.

## 7. Source assets: recover the hero, do not settle for a studio PNG

The source's hero is often a **section background** rather than an `<img>`.
On Elementor, fetch `wp-content/uploads/elementor/css/post-*.css` and grep
`url(...)`; the lifestyle shot is usually there. A catalogue PNG on black
reads much heavier than the source's photo and changes the page's whole
character.

Use `mediaUrl()` on the source upload path. In a managed runtime it becomes
`/media/...` (the CMS proxy); SmartImage then renders a plain `<img>` because
`/media` is not an Astro image host. That is expected — do not "fix" it by
whitelisting the proxy host for the image service.

## 8. Verification harness

Build with both origins set; a managed build reads `WP_SITE_URL`, while
`ASTRO_SITE` controls canonical/sitemap URLs:

```bash
ASTRO_SITE=https://<public-host> WP_SITE_URL=https://<cms-host> npm run build
node --env-file=.env server.js   # SSR PDP needs the WC keys at runtime
```

Route matrix: `/`, `/products/`, each `/collection/<slug>/`, one PDP, and the
retired `/shop` alias (expect 301 → `/products`).

Playwright checks that matter on a 70-variant PDP:

1. Dismiss consent (`[data-consent="reject"]`) before anything else.
2. Scroll the page, then set every `img.loading = 'eager'` and await
   `load`/`error` with a timeout. Headless Chromium can defer lazy `/_image`
   transforms indefinitely; a full-page artifact otherwise shows empty cards.
3. Hide a fixed promo bar before a **full-page** screenshot; it paints at the
   initial viewport position and looks like a mid-page overlay. Keep it in the
   viewport shot.
4. Assert, not just screenshot: initial colour/size/price/`variation_id`;
   click a non-default swatch → image, colour and variant change; click another
   size → size and variant change; add button enabled; size dialog opens.
5. Assert `document.body.scrollWidth === document.documentElement.clientWidth`
   at 390px. This is the cheapest guard against the min-content trap.
6. Collect `pageerror` and console errors; ignore only favicon/known map
   noise. Report an empty array.

Capture desktop (1440) and mobile (390), full-page and viewport, into the
project's `preview/` folder. Review the full-page composites visually — a
grid can pass every DOM assertion and still look wrong.

## 9. Gotchas

- `getCollection()` in SSR is a fast path, not a guarantee; keep the REST
  fallback and never let it fail the route.
- Remote `/_image` URLs are generated at request time and are slow on first
  hit; the screenshot harness must wait for decode.
- A hand-patched frontend must not be overwritten by `forge --overwrite`.
- A `/shop` route may be an operator redirect; keep it retired and let the
  redirect win (the scaffold's postbuild step removes a page it shadows).
- Do not rebuild a product page around a variant `<select>` when the source has
  a colour/size matrix: the matrix is the purchase surface, the select is the
  fallback.
