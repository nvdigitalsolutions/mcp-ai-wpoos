# On-site cart & checkout for a forged storefront

A forged Astro frontend can own add-to-cart, cart, checkout and payment while
WooCommerce stays the system of record. Nothing sends the shopper to the
WordPress cart or checkout URL.

## Architecture

```
PDP → local cart (localStorage) → /cart/ → sync → bridge session cart
    → /checkout/ (address → review → Stripe Payment Element) → /checkout/thanks/
```

- **Woo owns** products, prices, stock, tax, shipping, coupons, orders and the
  payment gateway.
- **The Astro app owns** the UI and a local cart that is reconciled into the
  Woo session only when the shopper continues to checkout.
- **The bridge owns** the WordPress side: it mints/forwards a Cart-Token, calls
  the Store API in-process, and returns camelCase documents.

## Local cart store

`src/lib/store/cart.ts`:

- One `localStorage` key (`…-cart-v1`); each line keyed `${productId}:${variantId}`
  (or `:simple`), carrying `price`, `image`, `href`, `qty`, and display
  `attributes`.
- `nvoos:cart-updated` fires on every write. The header badge and any open cart
  UI subscribe to it.
- A **separate session id** (`…-cart-session`) identifies the server cart. Do
  not derive it from the browser session or reuse it forever: the bridge sync is
  additive, so rotate the id immediately before each sync (`rotateCartSession()`).
  One clean server cart per checkout attempt, and no duplicate lines when the
  shopper returns to edit the local cart.
- `clearCart()` removes the lines **and** rotates the session. The checkout
  island calls it after a successful order.

## PDP wiring

Keep the existing inline variant script as the single source of truth for the
selection. A second, bundled `<script>` can read it from the DOM:

- Emit `productId`, `title`, canonical `href`, default `image`, `price` and the
  colour→size matrix in `data-pdp-data`.
- On submit, read the pressed colour label, the pressed size label and the
  current `[data-pdp-image]` `src`; look up the matching variant in the JSON.
- `addLine({ productId, variantId, price, image, href, qty, attributes })` with
  `Color`/`Size` labels for display. Send `variantId`: the bridge prefers it over
  attribute names, which differ between Woo installations.
- Show an `aria-live` confirmation (“Added to cart — Berry / 2XL”); never
  navigate away from the PDP.

Do not remove the inline script's no-JS fallback text and do not leave a form
`action` pointing at the Woo cart URL. A form with no action reloads the PDP if
JS is off; say that plainly in the `<noscript>` copy and offer a contact link.

## Header badge

- `<a href="/cart/">` plus an absolutely-positioned `<span data-cart-count>`.
- A module script imports `cartCount()`, paints on load, and re-paints on
  `nvoos:cart-updated` and `astro:after-swap` (view transitions replace the DOM).
- Keep the badge `aria-hidden`; put the count in the link's `aria-label`.

## Cart page

- `prerender = true` is fine: the shell is static and every line is client-side.
- Render empty, lines and summary from `readCart()`; qty input and remove button
  dispatch to `setLineQty`/`removeLine`.
- “Continue to checkout” POSTs `/api/cart/sync` with
  `x-nvoos-cart-session: <rotated id>` and the line list, asserts a non-empty
  `items`, then navigates to `/checkout/`.
- Render errors in an `aria-live` element; never advance on a failed sync.

## Checkout page

- `prerender = false`; read the bridge's public shop doc **server-side**
  (`/globals/shop`) and pass it to the React island. The browser never calls the
  CMS.
- The boot sequence is: read the session id → `GET /api/checkout` → set billing,
  shipping, payment method → `ready` (or `empty` when `totalItems === 0`).
- The form is deliberately two-step:
  1. Address → `POST /api/checkout` (`updateCheckoutCustomer`) → shipping rates
     and the advanced form appear.
  2. Review + Payment Element → `POST /api/checkout` with `stripe_source`
     payment data and `expectedTotal`.
- Only mount `@stripe/react-stripe-js` `<Elements mode="payment" amount=…>`
  when the shop doc names the embedded card gateway and carries a publishable
  key. Card data stays in Stripe's hosted fields.
- Show a plain note when the gateway is unavailable rather than a dead button.

## Post-payment: stay on the forged site

Woo's `payment_result.redirect_url` normally points at the WordPress
order-received URL. Prefer the local confirmation page:

```ts
if (status !== 'success' && redirectUrl) return { type: 'redirect', url: redirectUrl };
return { type: 'thanks', url: '/checkout/thanks/?order_id=…&order_key=…' };
```

A successful payment therefore lands on `/checkout/thanks/`, which reads the
key-gated invoice through the bridge. Honour the gateway redirect only for an
**unfinished** payment (3-D Secure or an off-site confirmation); blocking that
path would fail the order.

The thanks page validates `order_id` (digits) and `order_key`
(`wc_order_…` shape) before echoing anything, fetches the invoice server-side,
and renders a generic confirmation if the invoice cannot load.

## Proxy and CSRF

- The Astro BFF must forward the cart-session header; without it the bridge
  answers 400 and the cart “syncs” to nothing.
- Behind a managed proxy the Node process sees an internal host. Name the public
  host in `security.allowedDomains` so Astro's origin check trusts the forwarded
  host for POSTs.
- Keep the cart/checkout API on the same origin (`/api/*`). Cross-origin
  fetches need cookies, CORS and preflight for no benefit.

## Verification (Playwright)

1. Open `/products/`, take a product card link, open the PDP.
2. Add two different variants; assert the confirmation note and the header
   badge count.
3. `/cart/` shows one line per variant, the correct total and no missing images.
4. “Continue to checkout” returns 200 from `/api/cart/sync`; `/checkout/`
   reaches `data-checkout-phase="ready"`.
5. Fill an address, click Continue, then assert the review lines, total,
   shipping section and a mounted Stripe iframe.
6. **Stop before “Place order” when the publishable key is live.**
7. Re-run at 390 px and assert `scrollWidth - innerWidth === 0`.
8. Wait for `document.images` to settle before screenshots; a 1000×1000 PNG
   taken mid-decode looks like a broken product image.

## Copying a commerce kit into a new site

A kit lifted from another example may import modules that only exist there
(`../report/invoice`, `../content/portable-text`). Type-check immediately after
copying and delete or retype unused imports. Keep `src/lib/commerce/types.ts`
as the contract; never bind the UI to backend-specific field names.
