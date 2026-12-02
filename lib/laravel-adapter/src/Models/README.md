# Laravel Eloquent Models

## Purpose

Default Eloquent models for content and commerce rows when the host application
has not configured models of its own.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility | Override key |
|---|---|---|
| `NvoosPost` | Default content item model | `oos.content_model` |
| `NvoosTerm` | Default taxonomy term model | `oos.term_model` |
| `NvoosProduct`, `NvoosProductVariant` | Default catalogue rows | catalogue config |
| `NvoosOrder`, `NvoosOrderLine` | Default order and line rows | order config |
| `NvoosMlModel`, `NvoosMlAlias` | ML artifact and alias rows | `nvoos_ml_*` migrations |

## Inputs / Outputs / Neighbors

- **Reads from:** the Eloquent connection and tables the host configures.
- **Writes to:** those tables, but only through `../Adapter/ContentStore`, `OrderStore`, or `ProductCatalog`.
- **Upstream callers:** the adapter implementations, never the core directly.
- **Downstream collaborators:** `../../../core/src/Domain/Contract/` value shapes.

## Conventions

- Models carry relationships and casts only — no business rules, no queries with policy.
- An app with its own models points the config key at them; these classes are fallbacks, not a schema.
- Column names mirror the port payloads so an adapter never renames fields on the way through.
- Mass assignment stays guarded; writes arrive as explicit attributes from the adapter.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md)
- [`../../../core/src/Domain/Contract/ContentStoreInterface.php`](../../../core/src/Domain/Contract/ContentStoreInterface.php)
- [`../../../core/src/Domain/Contract/OrderStoreInterface.php`](../../../core/src/Domain/Contract/OrderStoreInterface.php)
- [`../../../core/src/Domain/Contract/ProductCatalogInterface.php`](../../../core/src/Domain/Contract/ProductCatalogInterface.php)
