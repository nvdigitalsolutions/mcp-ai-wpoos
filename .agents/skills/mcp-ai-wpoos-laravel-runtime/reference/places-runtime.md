# Laravel Places runtime (Places plan D7)

The Places domain is MIT `lib/core` (`Domain/Entity/Place*`, `Domain/ValueObject/Place*`,
`Domain/ValueObject/PlaceFilter`, `Domain/ValueObject/OpeningHours`,
`Domain/ValueObject/ReviewDistribution`,
`Domain/Contract/Place{Store,Provider,LinkAggregator}Interface`,
`Domain/Contract/PlaceFilterStoreInterface`,
`Domain/Contract/PlaceEnrichmentStoreInterface`, `Application/Places/PlacesService`,
`Tool/Places/*`). The Proprietary Laravel adapter hosts it; the WordPress host is
separate and lives in `addons/pro/includes/places/`.

## Migrations

- `lib/laravel-adapter/database/migrations/2026_12_03_100000_create_nvoos_places_tables.php`
  - `nvoos_places` — every filter/sort column is real (`featured`, `rating`, `views`,
    `reviews_count`, `price_level`, `type`, `created_at`); composite facts are JSON;
    `address_text` is materialised for portable free-text search (a JSON extraction
    spells differently on MySQL vs SQLite). No tenant column: the core contracts carry
    no tenant, and posts/products are install-wide content too.
  - `nvoos_place_terms` — `(taxonomy, slug)` unique, with the label the facet rail prints.
  - `nvoos_place_term` — unique pivot per (place, term).
- `lib/laravel-adapter/database/migrations/2026_12_10_100000_add_place_search_columns.php`
  - promotes `latitude`/`longitude` for the bounding box;
  - `nvoos_place_amenities(place_id, amenity, amenity_key)` with a folded key,
    because SQLite compares case-sensitively and MySQL does not.

## Aggregate and write tools

`Place` carries five aggregate fields beyond the reference row: `parentPlaceId`,
`relationshipType` (`contains`, `near`, `part_of`, `recommended_for` — mirroring
schema.org `containsPlace` / `containedInPlace`), `sourceUrl` (absolute http(s)
provenance, never identity), `reviewDistribution` (a `ReviewDistribution` keyed
1–5, 5 best; a list is refused, an all-zero map is absent) and `details` (residual
storage). Adapters write the **residual** only: `Place::MODELLED_DETAIL_KEYS` are
removed so one fact never travels twice. `PlaceDraft` lifts modelled keys back out
at the tool edge; `PlaceRow` always includes the five keys.

`create_place` refuses a `place_id` (create cannot overwrite), demands coordinates
all-or-nothing, geocodes only when an address part is supplied, and refuses
`hours_text`, `serve_days` and `video` by name. `update_place` is PATCH: an omitted
field keeps its value, `null` clears it, an empty list clears a collection; the
name cannot be cleared and self-parenting is refused. Detaching a parent clears
the relationship in the same write.

## Models and store

- `NvoosPlace` / `NvoosPlaceTerm` / `NvoosPlaceAmenity` cast `data` and the promoted types.
- `PlaceStore` implements `PlaceStoreInterface` and the opt-in
  `PlaceFilterStoreInterface` (never widen the base interface — that breaks the
  WordPress implementation):
  - filters apply **before** the page and `total` covers the whole selection;
  - facets count the **same filtered selection**, ordered count-desc then label;
  - ordering never drops an unrated row — a portable `CASE` prefix, because
    PostgreSQL sorts NULLs first on `DESC` while MySQL/SQLite do not;
  - price and amenity are SQL predicates; proximity is a bounding box in SQL plus
    an exact haversine in PHP (coordinates are required — unknown is not "near");
  - terms are written exactly (an empty list clears the axis); slugs are unique,
    derived, entity-decoded and stable on update;
  - the five aggregate fields round-trip through `data`; hydration drops an unknown
    relationship, a non-http source and a list distribution instead of failing the row.
- `ScanningPlaceFilterStore` is the correct-but-O(n) fallback;
  `PlacesService::search()` picks the native path when the store implements the
  filter contract.

## Binding

`PlaceStoreInterface` → `PlaceStore` plus a `PlacesService` factory built from an
`oos.places` config block whose provider keys are the **WordPress option names
verbatim** (`PlaceProviderConfig::fromArray()` reads them), overridden by
`nvoos_settings` rows. Bound with `bind`, not `singleton`, so a changed affiliate
id/key applies on the next request and an Octane worker never serves stale config.

## Tests

`lib/laravel-adapter/tests/PlacesStoreTest.php` (22 cases / 85 assertions) covers
the contract rules: round-trip, filter-before-page with a match on page 2, `total`
over the selection, address/term search, unrated-last-but-not-dropped, facets over
the filtered set, exact term replacement, slug uniqueness, idempotent delete,
grouped partner links, persisted `syncProvider`, config read at resolution time,
price/amenity/radius/open-now, the aggregate round-trip and defensive hydration.
Core-side coverage: `PlaceTest` (17), `ReviewDistributionTest` (7),
`PlaceDraftTest` (10), `PlacesWriteToolsTest` (31). The whole adapter suite is
849 tests / 4,434 assertions (2 skipped) and phpcs is clean.

## Gotchas

- Do not add a tenant column "for symmetry" — the core contracts have no tenant and
  the shared content model is install-wide; a tenant column would make the WordPress
  and Laravel hosts disagree.
- Do not replace the `CASE` ordering with `orderByDesc('rating')`; NULL ordering
  differs per engine and unrated rows would jump to the top (or vanish).
- `bind`, not `singleton`: partner config is per-request.
- `create_place` and `update_place` do **not** use `PlaceDraft::applyTo()`: a draft
  treats an empty collection as absent, which makes clearing a field impossible.
- WordPress stores the hierarchy in `post_parent` (null detaches) and the other
  four in post meta; the Laravel adapter packs all five into `data`.
- `import_places_from_html` and `find_bookable_places` are deferred, not missing:
  the first needs an HTML parser with its own tests, the second the booking
  availability contract.
