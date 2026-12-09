# WooCommerce Store API — cart/checkout compatibility notes

The bridge's embedded cart and checkout are thin mappers over WooCommerce's
Store API. The following cost a live debugging session against Woo 11.3.x.

## Endpoint shape

- The namespace is `/wc/store/v1`. Do **not** prefix it with `/wp-json` when the
  call goes through `rest_do_request()`; that helper already resolves the REST
  namespace, and the prefixed form 404s.
- Bootstrap the cart with `GET /cart`. Older code used `POST /cart`; Woo 11
  answers 404. A GET both creates the session cart and returns its token.
- Keep the returned `Cart-Token` per session and send it on every subsequent
  cart call.

## Cart-Token and Nonce

- Woo reads the cart token from `$_SERVER['HTTP_CART_TOKEN']` — not from the
  synthetic `WP_REST_Request` you build for `rest_do_request()`. Set the server
  value before dispatch and restore it afterwards (the process may serve another
  request later).
- Cart mutations also need the Store API nonce. Mint one per sync
  (`wp_create_nonce('wc_store_api')`) and forward it; a stale nonce fails the
  mutation while the read still works, which looks like “the cart empties on
  reload”.
- Both values belong in the session record, not in a cookie the browser can
  edit.

## Money is minor units

Store API prices (`prices.price`, `prices.currency_minor_unit`, line totals) are
**minor-unit strings**. A `2250` item is `22.50` when
`currency_minor_unit = 2`. Every mapper that builds a camelCase document must
divide by `10 ** currency_minor_unit`; skip it and the storefront renders
`$2,250.00`.

## Counts

- `totals.total_items` is a **quantity count**, not a subtotal. Map it to
  `totalItems` and keep `totalPrice` (minor units) separate.
- Woo's `item_count` in the cart response follows the same rule.

## Variations

- Prefer an explicit `variation_id` / `variantId` from the storefront. Display
  labels are presentation, and attribute taxonomy names differ per site
  (`attribute_pa_color` vs `attribute_color`).
- Validate the id before using it: `wc_get_product($id)` and
  `is_a($product, 'WC_Product_Variation')`. A stale id must fall back to the
  product's purchasable variation, not throw.

## Session cart reconciliation

- A sync is **additive**. Rotate the storefront's cart-session id before each
  checkout attempt so the shopper gets exactly one server cart; otherwise
  returning to the cart and continuing again doubles every line.
- After a successful order the session cart is consumed — clear the stored cart
  token so the next sync bootstraps a fresh cart.
- The proxy in front of the bridge must forward the session header
  (`x-nvoos-cart-session`). The bridge keys the server cart by it and returns
  400 when it is missing; a proxy that strips unknown headers turns every sync
  into a silent no-op. A forged site's generated `managed-proxy.ts` forwards it
  by default.

## Response mapping

The Store API returns snake_case. Keep the public contract camelCase and map in
one place:

| Store API | Contract |
|---|---|
| `items[].id` | `productId` |
| `items[].variation_id` | `variantId` |
| `items[].variation[]` | `attributes` + `variant` |
| `items[].name` | `name` |
| `items[].quantity` | `qty` |
| `items[].prices.price` (minor) | `price` (major) |
| `totals.total_items` | `totals.totalItems` |
| `payment_result.payment_status` | `paymentResult.paymentStatus` |
| `payment_result.redirect_url` | `paymentResult.redirectUrl` |

Carry the selected variation into the checkout document (`variant` as a display
string, `attributes` as `{ name, value }[]`). Without it, two variants of one
product render as two identical review lines — the shopper cannot tell which
is which. **The storefront's zod schema strips unknown keys**: add the new
fields to `checkoutDocSchema` too, or the component never sees them even when
the bridge sends them.

## Verification sequence

Run this before touching the UI:

```bash
SID="probe-$(date +%s)"
curl -s -X POST "$SITE/api/cart/sync" \
  -H 'content-type: application/json' \
  -H "x-nvoos-cart-session: $SID" \
  -d '{"lines":[{"productId":123,"qty":1}]}'
curl -s "$SITE/api/checkout" -H "x-nvoos-cart-session: $SID"
```

Expect: one item with a **major-unit** price, `totalItems` equal to the quantity
sum, and a `paymentMethod` matching the enabled gateway. If the second call
returns an empty cart, the session header or the cart token did not survive the
proxy.

## Payment

- The Store API returns `payment_result` on checkout. With the Stripe gateway
  and `stripe_source` payment data, a successful charge reports
  `payment_status: 'success'` and a redirect URL at the WordPress
  order-received page.
- A storefront that must not link out should use that URL only when the payment
  is **not** finished (3-D Secure / off-site confirmation) and otherwise show
  its own key-gated confirmation page.
- Never place a real order to test a live publishable key. Assert that the
  hosted Payment Element mounts, then stop.

## Bridge settings on a cutover

Two settings on the forge bridge point at different hosts; swapping them is the
most common managed-storefront misconfiguration.

- **Revalidate URL**: the public **frontend** `/api/revalidate`, not the CMS.
  The CMS has no route and answers 404. Verify a signed `POST` returns `200 ok`.
  The revalidate hop is independent of the GitHub dispatch and is what purges
  the managed cache in seconds.
- **Forms origins**: include the public frontend origin. The managed proxy
  sends the frontend `Origin` to WordPress, so a CMS-only allowlist answers
  `403 nvoos_forge_bad_origin` on every submission. Probe with a nonexistent
  form id: an allowed origin reaches the form lookup (`404 form_not_found`); a
  disallowed origin is rejected at the origin gate.
- Health: `formsOriginsCount`, `formsConfigured`, `rebuildConfigured` (enable +
  URL + token + secret). A configured URL with the flag off still reports
  `false`.
- **Do not enable the rebuild dispatch until the default branch contains the
  storefront.** `repository_dispatch` runs from the default branch; if it
  predates the checkout code, the rebuild force-pushes an older artifact over
  the live one. Merge the feature branch first, then set a repo-scoped token
  and enable.

## Shipping-rate dependency

On-site checkout needs at least one Woo shipping rate. A 401 from the
fulfilment plugin, or a newly connected store with no synced variants, returns
an empty package and leaves the customer at a dead end. Verify a real address
in the Playwright address step before declaring the store live; see the forge
reference `onsite-cart-and-checkout.md`.
