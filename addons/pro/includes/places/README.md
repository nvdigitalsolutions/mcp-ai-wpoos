# Places partner & domain adapters

## Purpose

Partner link builders and the WordPress storage adapter for the framework-agnostic Places domain — and nothing else.

## Tier

| | |
|---|---|
| **Distribution** | Pro |
| **PHP target** | 8.1+ for the partner classes; the domain adapters declare nothing on PHP < 8.2 or without `lib/core` |
| **Loaded by** | `addons/pro/includes/tools/places/init.php` (requires every file in this folder) |
| **Optional dependencies** | none; `lib/core` is required for the four domain adapters to declare their classes |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_Place_Provider` (base) | `class-wp-mcp-ai-place-provider.php` | The three partner classes, `WP_MCP_AI_Places_Runtime`, `WP_MCP_AI_Place_CPT` |
| `WP_MCP_AI_Place_Provider_Tripadvisor` | `class-wp-mcp-ai-place-provider-tripadvisor.php` | `place_providers` tool, settings page, runtime |
| `WP_MCP_AI_Place_Provider_Booking` | `class-wp-mcp-ai-place-provider-booking.php` | same |
| `WP_MCP_AI_Place_Provider_Ubereats` | `class-wp-mcp-ai-place-provider-ubereats.php` | same |
| `WP_MCP_AI_Place_Mapper` | `class-wp-mcp-ai-place-mapper.php` | `WP_MCP_AI_Place_Store`, tests |
| `WP_MCP_AI_Place_Store` | `class-wp-mcp-ai-place-store.php` | `WP_MCP_AI_Places_Runtime` |
| `WP_MCP_AI_Places_Provider_Delegator` | `class-wp-mcp-ai-places-provider-delegator.php` | `WP_MCP_AI_Places_Runtime` |
| `WP_MCP_AI_Places_Runtime` | `class-wp-mcp-ai-places-runtime.php` | Tools and future CLI/REST callers |

The four adapter classes implement contracts from `lib/core`:

- `WP_MCP_AI_Place_Store` → `PlaceStoreInterface`
- `WP_MCP_AI_Places_Provider_Delegator` → `PlaceProviderInterface`

`WP_MCP_AI_Places_Runtime::service()` returns the shared `Nvoos\Core\Application\Places\PlacesService`.

## Inputs / Outputs / Neighbors

- **Reads from:** `mcp_ai_place` posts, the `_place_*` meta, the `mcp_ai_place_type` / `_location` / `_tag` taxonomies, and the `wp_mcp_ai_place_settings` option.
- **Writes to:** the same CPT and meta (through `WP_MCP_AI_Place_Helper::save_place_meta()`), the three taxonomies, and the provider transients (`nvoos_ta_*`, successful responses only).
- **Upstream callers:** `addons/pro/includes/tools/places/` (tools + bootstrap), `addons/pro/includes/admin/class-wp-mcp-ai-place-settings-page.php`.
- **Downstream collaborators:** `lib/core/src/{Domain,Application}/Places/` (contracts, entities, `PlacesService`), `addons/pro/includes/helpers/class-wp-mcp-ai-place-helper.php`.
- **Events fired:** `wp_mcp_ai_place_provider_links`, plus core WordPress hooks via `wp_insert_post` / `wp_set_object_terms`.
- **Events listened to:** none at file scope; the store attaches its `posts_search` / `posts_clauses` filters only for the duration of one `WP_Query`.

## Conventions

- **Partner classes are static and never fetch on `links()`.** A grid renders a link per card; enrichment is an explicit, admin-gated call.
- **Providers parse; the store persists.** `PlaceProviderInterface::sync()` returns a copy of the entity. It must not call `update_post_meta()`, and it must not store licensed content (Tripadvisor reviews, Booking availability, Uber Eats menus).
- **Link grouping is a partner-terms invariant.** Reviews, booking and ordering stay in separate `PlaceLinks` lists; never concatenate them into one CTA row.
- **`lib/core` is optional at file scope.** Every adapter starts with a `class_exists` / `interface_exists` guard and `return`s when the kernel is absent, because a base+pro install ships without `lib/`.
- **Ordering must not drop rows.** Meta sorts join a grouped subquery and order on `COALESCE(value, 0)`; do not replace them with `meta_key` + `meta_value_num`.
- **Facets are computed from the filtered id set**, never from `get_terms()` counts.
- Post-meta keys use the `_place_` prefix; new keys belong in `wp_mcp_ai_register_place_meta()` before they are referenced here.

## Tests

```bash
# WordPress side (Docker one-off runner for this repo)
vendor/bin/phpunit tests/test-places-store.php tests/test-places-providers.php --no-coverage
```

`tests/test-places-store.php` covers the round-trip, query/filter/order semantics (including the unrated-place regression), facet counting, save parity with the helper, the three legacy hours shapes and the provider delegation. `tests/test-places-providers.php` covers the partner parsers, affiliate parameters, the 24-hour cache rule and the admin-only preview gate.

## Also Load

- [`.context/conventions.md`](../../../../.context/conventions.md) — naming + style (always)
- [`.context/security-checklist.md`](../../../../.context/security-checklist.md) — capability gates, meta sanitisation (always)
- [`.context/pro-vs-base.md`](../../../../.context/pro-vs-base.md) — the `lib/core` boundary
- [`CLAUDE.md`](../../../../CLAUDE.md) — PHP compat, two-gate sanitisation
- [`addons/pro/includes/tools/places/README.md`](../tools/places/README.md) — tool inventory, data model, partner terms

## See Also

- Parent folder: [`addons/pro/includes/`](../)
- Domain layer: `lib/core/src/Domain/` and `lib/core/src/Application/Places/`
- Forge normaliser: [`examples/nvoos-astro-forge/lib/places.ts`](../../../../examples/nvoos-astro-forge/lib/places.ts)
