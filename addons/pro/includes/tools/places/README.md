# Places Management Toolkit

> A place/directory record, its browse facets, and the outbound partner links a
> directory renders — Tripadvisor, Booking.com and Uber Eats.

## Purpose

Create, import, enrich and publish place records (attractions, restaurants,
hotels, shops, services) with the facts a destination directory needs: address
and coordinates, opening hours, price level, rating, gallery, contact details
and ownership state.

The toolkit is also the **data source for a headless build**. The CPT is
registered with `show_in_rest`, and every `_place_*` fact is registered as
REST-visible post meta, so a static Astro/Next/mobile client can read the whole
record instead of just a title and a paragraph.

## Tool inventory

| Tool | Slug | Description |
|------|------|-------------|
| Create Place | `create_place` | Register a place with address, coordinates, hours, socials, rating and partner URLs |
| Get Place | `get_place` | Fetch one place by id |
| List Places | `list_places` | List/filter places (type, location, tag, search) |
| Update Place | `update_place` | Modify an existing place |
| Delete Place | `delete_place` | Remove a place |
| Research Place | `research_place` | AI-assisted place research |
| Search and Save Places | `search_and_save_places` | Search an external source and persist results |
| Enrich Place Details | `enrich_place_details` | Fill contact, hours and descriptive facts |
| Enrich Place Coordinates | `enrich_place_coordinates` | Geocode/resolve missing coordinates |
| Import Places | `import_places` | Bulk import from structured data |
| Import Places from HTML | `import_places_from_html` | Extract listing data from a page |
| Find Bookable Places | `find_bookable_places` | Find places with a bookable/partner surface |
| Place Providers | `place_providers` | Read or sync Tripadvisor / Booking.com / Uber Eats links and identifiers. `links` returns a flat `links` list (legacy) **and** a `groups` object that keeps reviews, booking and ordering apart |

## Data model

### Post type

`mcp_ai_place` — `public => false`, `show_in_rest => true`. The toolkit owns
the REST surface; the legacy front end is not used. REST base: `wp/v2/mcp_ai_place`.

### Taxonomies (all `show_in_rest`)

| Taxonomy | REST base | Role |
|----------|-----------|------|
| `mcp_ai_place_type` | `wp/v2/mcp_ai_place_type` | Hierarchical categories (Restaurant, Hotel, …) |
| `mcp_ai_place_location` | `wp/v2/mcp_ai_place_location` | Hierarchical "where to go" facet (Negril, Montego Bay, …) |
| `mcp_ai_place_tag` | `wp/v2/mcp_ai_place_tag` | Free-form features (Live music, Ocean view, …) |

Default `mcp_ai_place_type` terms are seeded on registration: restaurant, cafe,
hotel, attraction, museum, park, shopping, entertainment, business, service.

### Meta (registered with `show_in_rest` + a JSON Schema)

| Group | Keys |
|-------|------|
| Identity | `_place_type`, `_place_source_url`, `_place_relationship_type` |
| Address | `_place_address`, `_place_address_components`, `_place_city`, `_place_state`, `_place_country`, `_place_postal_code` |
| Geo | `_place_latitude`, `_place_longitude` |
| Contact | `_place_phone`, `_place_email`, `_place_website` |
| Social | `_place_facebook`, `_place_instagram`, `_place_twitter`, `_place_youtube` |
| Commerce | `_place_price_level` (1–4), `_place_rating` (0–5) |
| Hours | `_place_business_hours` |
| Media | `_place_gallery`, `_place_amenities` |
| Listing | `_place_view_count`, `_place_reviews_count`, `_place_review_distribution`, `_place_featured`, `_place_details` |
| Providers | `_place_tripadvisor`, `_place_tripadvisor_location_id`, `_place_booking`, `_place_booking_hotel_id`, `_place_ubereats`, `_place_ubereats_store_id`, `_place_provider_sync`, `_place_google_place_id` |

Meta registration is gated on `enable_places_management` and runs on
`init` priority 20.

**Headless note:** these are protected meta. The `auth_callback` requires
`edit_posts`, so an unauthenticated REST read returns the post, its taxonomies
and its content, but **not** the meta. A build must authenticate (Application
Password) to receive the address, coordinates, hours and rating. The Astro
forge warns once per build when it sees records without meta.

## Domain layer (Option A)

The directory's vocabulary — `Place`, `PlaceQuery`, `PlaceRating`, `OpeningHours`,
`PlaceLinks` — lives in `lib/core` (MIT) so the same rules serve the WordPress
runtime and the Laravel one. WordPress storage stays here (Proprietary).

| Piece | Where | Role |
|-------|-------|------|
| Domain + application | `lib/core/src/{Domain,Application}/Places/` | Entities, value objects, contracts, `PlacesService`, landing policy, paths |
| `WP_MCP_AI_Place_Mapper` | `includes/places/class-wp-mcp-ai-place-mapper.php` | `WP_Post` ↔ `Place`; parses the three legacy hours shapes and normalises 12-hour clocks |
| `WP_MCP_AI_Place_Store` | `includes/places/class-wp-mcp-ai-place-store.php` | Implements `PlaceStoreInterface` over the CPT |
| `WP_MCP_AI_Places_Provider_Delegator` | `includes/places/class-wp-mcp-ai-places-provider-delegator.php` | Adapts the static partner classes to `PlaceProviderInterface`; parsing only, no persistence |
| `WP_MCP_AI_Places_Runtime` | `includes/places/class-wp-mcp-ai-places-runtime.php` | Builds the shared `PlacesService` |

Behaviour worth knowing:

- **Ordering keeps unrated places.** Each meta sort joins a grouped subquery and
  orders on `COALESCE(value, 0)`. The tempting `meta_key` + `meta_value_num`
  sort INNER JOINs and silently removes every place without the key.
- **Facets are counted over the filtered selection**, never from `get_terms()`,
  whose counts ignore the active filter and include drafts.
- **Search reaches the address.** WordPress searches title and content; the
  adapter widens the clause to the address meta keys.
- **`save()` writes through `WP_MCP_AI_Place_Helper::save_place_meta()`**, so the
  tool path and the adapter path cannot drift. The three taxonomies are written
  exactly — an empty list clears the axis.
- **`_thumbnail_id` is never written.** The entity carries image URLs, not
  attachment ids; the featured image is prepended to `gallery` on read.
- **`find()` reads drafts; `query()` publishes only.** A single-record lookup
  serves an edit screen; the catalogue is the public surface.

All four files return early when `lib/core` is absent (a base+pro install), so
`init.php` can require them unconditionally.

## Partner integrations

The toolkit is an aggregator: the listing is yours, the reviews and the
transaction belong to the partner. `place_providers` makes that boundary
explicit.

### Actions

| Action | Purpose | Writes? |
|--------|---------|---------|
| `links` | Return the outbound links a page may render | No |
| `sync` | Parse and persist a partner URL/id (`dry_run` supported) | Yes |
| `lookup` | **Admin-only** Tripadvisor search/details/reviews preview | No |

`sync` persists identifiers and canonical URLs only. Licensed partner content
is never written to the database. The tool does not call a partner API on this
path: it resolves the place through `WP_MCP_AI_Places_Runtime::service()` and
calls `PlacesService::syncProvider()`, the same use case the REST surface and a
forge build exercise. `dry_run` uses `previewProviderSync()` — the same parser
without the save — so the preview reports the ids a real sync would store. The
API surface is `lookup`, which is admin-only and never persists its response.

### Tripadvisor — Content API

- Base: `https://api.content.tripadvisor.com/api/v1` (`location/search`,
  `/location/{id}/details|reviews|photos`), `key` + `language` query params.
- **Display rules (API Master Terms):** mandatory attribution (marks + a link
  back to the listing), **all displays non-indexable and closed to crawlers**,
  cache **24 hours maximum** for APIs not billed on usage, no selective display
  of ratings/reviews, and **no Tripadvisor content next to a third-party
  booking function** (so never beside a Booking.com CTA).
- Consequently the default `tripadvisor_display_mode` is **`link_only`**: store
  the location id + canonical URL and link out. `runtime` returns an
  admin-only preview plus `display_rules` (`indexable: false`,
  `cache_hours: 24`) for a managed SSR surface that can enforce them.
- A static forged site must stay `link_only` — a build-time HTML page cannot be
  non-indexable or 24-hour-cached.

### Booking.com — affiliate deep links

- Affiliate links append `aid` (affiliate id) and an optional `label`;
  `selected_currency` and `lang` are added when configured.
- `checkin`, `checkout`, `group_adults` and `no_rooms` are accepted by the
  deep-link helper for search links.
- A numeric hotel id alone has no country/slug, so it becomes a
  `searchresults.html?ss=<id>` URL.
- The Demand API requires an approved partner credential and is **fail-closed**:
  `availability()` returns `WP_Error` unless `booking_demand_api_key` is set and
  a handler is attached via `wp_mcp_ai_place_booking_availability`. It never
  scrapes and never fabricates availability.

### Uber Eats — store deep links

- Developer access is merchant-side (Marketplace APIs; written approval).
  There is no consumer-ordering API, so a directory links to the store:
  web `https://www.ubereats.com/store/<slug>/<UUID>`.
- The app scheme `ubereats://store/browse?client_id=eats&storeUUID=<UUID>` is
  available to native clients; the web link is the canonical `href`.
- Tracking parameters are market-dependent. The id is appended **only** when
  both `ubereats_affiliate_id` and `ubereats_affiliate_param` are set; a
  malformed parameter name is ignored with a scaffold warning.

### Link descriptors

Each link carries `provider`, `label`, `url`, `kind`
(`reviews` | `booking` | `ordering`), `rel`, `target`, `disclosure` and
`attribution`. Affiliate links use `rel="sponsored nofollow noopener"` and a
commission disclosure. Tripadvisor uses `rel="noopener"` (editorial
attribution). `wp_mcp_ai_place_provider_links` filters the aggregate.

## Settings

Option: `wp_mcp_ai_place_settings` (Places → Settings).

| Key | Provider | Purpose |
|-----|----------|---------|
| `enable_providers` | all | Master switch for partner links |
| `tripadvisor_api_key` | Tripadvisor | Content API key (password field) |
| `tripadvisor_partner_id` | Tripadvisor | Appended as `m=` to listing links |
| `tripadvisor_language` | Tripadvisor | Content API `language` (default `en`) |
| `tripadvisor_display_mode` | Tripadvisor | `link_only` (default) or `runtime` |
| `booking_affiliate_id` | Booking.com | Appended as `aid=` |
| `booking_label` | Booking.com | Placement prefix (`<prefix>-<slug>`) |
| `booking_currency` | Booking.com | ISO 4217 → `selected_currency` |
| `booking_language` | Booking.com | → `lang` |
| `booking_demand_api_key` | Booking.com | Approved partner credential; absence keeps the Demand API off |
| `ubereats_affiliate_id` | Uber Eats | Tracking id |
| `ubereats_affiliate_param` | Uber Eats | Query parameter carrying the id |

## Registration

- CPT, taxonomies and meta: `addons/pro/includes/tools/places/init.php`
  (`init`, and `init` priority 20 for meta).
- Provider classes: `addons/pro/includes/places/`.
- Domain adapters: `addons/pro/includes/places/` (mapper, store, delegator,
  runtime), required by `init.php` and inert without `lib/core`.
- Gated on `enable_places_management` (and the Pro addon).
- REST ordering: `orderby=rating|views|reviews|featured` maps to the matching
  numeric meta key.
- URL shape for the domain layer defaults to `/places`, `/what-to-do`,
  `/where-to-go` and is filterable: `wp_mcp_ai_places_base_path`,
  `wp_mcp_ai_places_category_base_path`, `wp_mcp_ai_places_location_base_path`,
  `wp_mcp_ai_places_hide_locations`. The landing floor is
  `wp_mcp_ai_places_landing_min_places` (default 5).

## Standards

- schema.org `LocalBusiness` subtypes + `openingHoursSpecification`
  (Google's documented `hh:mm`, `00:00`/`00:00` for a closed day,
  `00:00`/`23:59` for 24 hours).
- Tripadvisor Content API and API Master Terms.
- Booking.com affiliate programme (Affiliate ID + label).
- Uber Eats Marketplace APIs (merchant-side) and store deep links.

## See also

- [Pro Toolkits index](../../../docs/toolkits/README.md)
- [Place CPT class](../../class-wp-mcp-ai-place-cpt.php)
- [Astro Forge Places preset](../../../../../examples/nvoos-astro-forge/lib/places.ts)
