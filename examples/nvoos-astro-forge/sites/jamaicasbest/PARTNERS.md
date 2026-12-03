# Partner go-live — Tripadvisor, Booking.com, Uber Eats

## Status

No partner identifier is configured on this site. All three providers render
nothing until an id or a tracking URL is set; the directory ships with plain
outbound links only.

**Uber Eats does not operate in Jamaica.** `https://www.ubereats.com/jm`
answers 404 ("Nothing to eat here…") and the site's own locale list has no `JM`
entry. Do not add Uber Eats links to jamaicas.best unless the service launches
there.

## Why links only

| Partner | Surface | What we do |
|---|---|---|
| Tripadvisor | Content API (licensed) + affiliate links | Link only. A static page cannot meet the API's attribution, non-indexable and 24-hour-cache rules. |
| Booking.com | Affiliate deep links; Demand API (agreement) | Property URL + `aid`/`label`. The Demand API is left to approved partners. |
| Uber Eats | Merchant-side Marketplace APIs; network affiliate links | Store deep link only. No consumer-ordering API exists. |

## What to obtain, in order

### 1. Booking.com — global, direct, do this first

1. Apply at <https://www.booking.com/affiliate-program/v2/index.html>.
2. Copy the numeric **Affiliate ID (AID)** from the partner dashboard.
3. Set it in the forge profile (`places.providers.booking.affiliateId`) and in
   WordPress (`booking_affiliate_id`).
4. Keep the label prefix `jamaicasbest`; every click is reported as
   `jamaicasbest-<place-slug>`.
5. Expected URL shape:

   ```
   https://www.booking.com/hotel/jm/<property>.html
     ?aid=<AID>&label=jamaicasbest-<slug>&selected_currency=JMD&lang=en
   ```

Only the hotel records in the feed can carry a Booking.com link (19 at the
time of migration). Do not invent a property URL for a restaurant.

### 2. Tripadvisor — two supported paths

**A. Network-issued tracking URL (preferred).** Tripadvisor's programme is
distributed through affiliate networks; the network dashboard generates a
tracking link for any Tripadvisor page. Paste that link into
`places.providers.tripadvisor.trackingUrl` (WordPress:
`tripadvisor_tracking_url`). The builder appends the listing URL as `u=`,
URL-encoded, and merges any query string the tracking link already carries.

**B. Direct partner id (legacy).** If the programme issued a bare partner id,
set `places.providers.tripadvisor.partnerId` (`tripadvisor_partner_id`). It is
appended as `m=`.

Tripadvisor's public FAQ states commission is paid on **hotel** bookings. The
directory's restaurant and attraction links are attribution and click-through,
not a bookable inventory feed.

Never copy Tripadvisor reviews, ratings or photos into the static build — the
Content API's terms require a non-indexable, attributed, maximally-24-hour
cache display, and forbid placing that content beside another party's booking
function.

### 3. Uber Eats — only if a programme is actually issued

Uber Eats affiliate campaigns run through Impact. If a campaign is issued for
a market the directory serves:

1. Copy the **tracking link** from the Impact dashboard.
2. Set `places.providers.ubereats.trackingUrl` (`ubereats_tracking_url`).
3. The store URL is appended as `u=`.

Do **not** treat `ubereats_affiliate_id` + `ubereats_affiliate_param` as an
affiliate integration. A bare query parameter is analytics-only and is not
attributed by the network; it is retained solely for markets that explicitly
issue one. A tracking URL always wins over the id/param pair.

## Compliance rules the code enforces

- A tracking URL that is not an absolute `http(s)` URL is ignored, with the
  id-or-plain fallback. A typo can never replace a working partner link with a
  dead one.
- A monetised link carries `rel="sponsored nofollow noopener"` and the
  provider's disclosure string. This follows Google's link-spam policy
  (`sponsored`/`nofollow` for paid links) and FTC clear-and-conspicuous
  disclosure. A plain Tripadvisor attribution link stays editorial
  (`rel="noopener"`).
- Tripadvisor links are grouped away from Booking.com and Uber Eats CTAs, so
  the display-rule separation is a property of the data.
- No cloaking, no redirect shorteners, no hidden affiliate parameters: the
  rendered `href` is the monetised URL.
- The disclosure is rendered by the provider card beside the links, not only
  in a footer.

## Where the settings live

| Layer | Keys |
|---|---|
| Forge profile | `places.providers.tripadvisor.{partnerId,trackingUrl}`, `.booking.{affiliateId,label,currency,language}`, `.ubereats.{trackingUrl,affiliateId,affiliateParam}` |
| WordPress | Settings → NV oOS → Places → `tripadvisor_partner_id`, `tripadvisor_tracking_url`, `booking_affiliate_id`, `booking_label`, `booking_currency`, `booking_language`, `ubereats_tracking_url`, `ubereats_affiliate_id`, `ubereats_affiliate_param` |
| Laravel | `NVOOS_PLACES_TRIPADVISOR_PARTNER_ID`, `NVOOS_PLACES_TRIPADVISOR_TRACKING_URL`, `NVOOS_PLACES_BOOKING_AFFILIATE_ID`, `NVOOS_PLACES_UBEREATS_TRACKING_URL`, … (see `lib/laravel-adapter/config/nvoos.php`) |

## Verify before launch

- Build a scratch copy with a dummy id and inspect the rendered anchors:
  Booking must carry `aid=` and `label=jamaicasbest-<slug>`; every monetised
  Tripadvisor/Uber link must start on the tracking host and contain
  `u=<encoded destination>`; `rel` must contain `sponsored`.
- Confirm the disclosure text is visible next to the link.
- Never ship the dummy id. Blank identifiers are the correct state until a
  programme approves the site.

## Programme references

- Booking.com Affiliate Program: <https://www.booking.com/affiliate-program/v2/index.html>
- Booking.com AID/label reporting: <https://affiliates.support.booking.com/>
- Tripadvisor Affiliate Program: <https://www.tripadvisor.com/affiliates>
- Tripadvisor Terms: <https://www.tripadvisor.com/vpages/affiliates_terms.html>
- Uber Eats affiliate (merchant/Impact): <https://help.uber.com/en/merchants-and-restaurants/article/uber-eats-affiliate-program>
- Google link-spam policy: <https://developers.google.com/search/docs/essentials/spam-policies#link-spam>
