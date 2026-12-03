# Laravel Places runtime (v1.2.29, Places plan D7)

The Places domain is MIT `lib/core` (`Domain/Entity/Place*`, `Domain/ValueObject/Place*`,
`Domain/Contract/Place{Store,Provider,LinkAggregator}Interface`,
`Application/Places/PlacesService`). The Proprietary Laravel adapter hosts it; the
WordPress host is separate.

## Migration

`lib/laravel-adapter/database/migrations/2026_12_03_100000_create_nvoos_places_tables.php`

- `nvoos_places` — every filter/sort column is real (`featured`, `rating`, `views`,
  `reviews_count`, `price_level`, `type`, `created_at`); composite facts are JSON;
  `address_text` is materialised for portable free-text search (a JSON extraction
  spells differently on MySQL vs SQLite). No tenant column: the core contracts carry
  no tenant, and posts/products are install-wide content too.
- `nvoos_place_terms` — `(taxonomy, slug)` unique, with the label the facet rail prints.
- `nvoos_place_term` — unique pivot per (place, term).

## Models and store

- `NvoosPlace` / `NvoosPlaceTerm` cast `data` and the promoted types.
- `PlaceStore` implements all six `PlaceStoreInterface` methods:
  - filters apply **before** the page and `total` covers the whole selection;
  - facets count the **same filtered selection**, ordered count-desc then label;
  - ordering never drops an unrated row — a portable `CASE` prefix, because
    PostgreSQL sorts NULLs first on `DESC` while MySQL/SQLite do not;
  - terms are written exactly (an empty list clears the axis); slugs are unique,
    derived, entity-decoded and stable on update.

## Binding

`PlaceStoreInterface` → `PlaceStore` plus a `PlacesService` factory built from an
`oos.places` config block whose provider keys are the **WordPress option names
verbatim** (`PlaceProviderConfig::fromArray()` reads them), overridden by
`nvoos_settings` rows. Bound with `bind`, not `singleton`, so a changed affiliate
id/key applies on the next request and an Octane worker never serves stale config.

## Tests

`lib/laravel-adapter/tests/PlacesStoreTest.php` (10 cases) covers the contract rules:
round-trip, filter-before-page with a match on page 2, `total` over the selection,
address/term search, unrated-last-but-not-dropped, facets over the filtered set,
exact term replacement, slug uniqueness, idempotent delete, grouped partner links,
persisted `syncProvider`, and config read at resolution time. The whole adapter suite
is 804 tests / 4,145 assertions and phpcs (2,401 files) is clean.

## Gotchas

- Do not add a tenant column "for symmetry" — the core contracts have no tenant and
  the shared content model is install-wide; a tenant column would make the WordPress
  and Laravel hosts disagree.
- Do not replace the `CASE` ordering with `orderByDesc('rating')`; NULL ordering
  differs per engine and unrated rows would jump to the top (or vanish).
- `bind`, not `singleton`: partner config is per-request.
