# Laravel Tool Registration

## Purpose

Registers framework-agnostic core tools with the Laravel registry — manifest
first, with an explicit catalogue of self-contained tools as the fallback.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `ManifestToolRegistrar` | Registers every slug the readiness manifest marks `ready`; reflection supplies constructor arguments from the container and skips a tool it cannot build |
| `CoreToolCatalogue` | Explicit list of tools whose constructor needs nothing but the error factory; the safety net for slugs the manifest has not classified |

## Inputs / Outputs / Neighbors

- **Reads from:** `Application\Tool\ToolReadiness` decisions and the service container.
- **Writes to:** the in-memory `ToolRegistry`, plus a skipped list with reasons for the health report.
- **Upstream callers:** `../ServiceProvider/README.md` during boot.
- **Downstream collaborators:** `../../../core/src/Tool/` and `../../../core/src/Application/Tool/ToolRegistry.php`.

## Conventions

- The manifest is the policy; the catalogue is a fallback, not a second policy.
- A tool joins the catalogue only after its constructor is verified self-contained — the test suite enforces it.
- An unbuildable constructor is skipped with a reason, never fatal: one broken tool must not take the host down at boot.
- The catalogue is explicit and grouped by why each family qualifies; do not replace it with blanket reflection.

## Tests

```bash
vendor/bin/phpunit tests/CoreToolCatalogueTest.php
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../../../core/src/Tool/README.md`](../../../core/src/Tool/README.md)
- [`../../../core/src/Domain/Contract/ToolInterface.php`](../../../core/src/Domain/Contract/ToolInterface.php)
- [`../Health/README.md`](../Health/README.md) — reports what registered
