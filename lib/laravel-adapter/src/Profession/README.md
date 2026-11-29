# Laravel Profession Catalogue

## Purpose

Merges the code-owned profession base with the tenant-owned overlay into one
read model, so every surface renders the same profession.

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
| `OverlayProfessionRepository` | Reads the base catalogue and overlays tenant edits, one merged result per profession |
| `JsonProfessionOverlay` | Reads and writes the tenant overlay as JSON |

## Inputs / Outputs / Neighbors

- **Reads from:** the versioned base directory or licensed catalogue at `oos.professions.path`, plus the tenant overlay.
- **Writes to:** the tenant overlay only — the base is read-only reference data.
- **Upstream callers:** `Adapter\ProfessionRepository`, `list_professions`, `get_profession`, `save_profession`.
- **Downstream collaborators:** `../../../core/src/Domain/Contract/ProfessionRepositoryInterface.php` and `ProfessionOverlayInterface.php`.

## Conventions

- The overlay wins per slug; a tenant edit must appear on every surface, not only where it was written.
- The base is versioned reference data — never edited at runtime.
- A missing overlay entry is normal, not an error; the base row stands alone.
- Writes validate before they persist; a malformed overlay row is skipped with a reason.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md)
- [`../../../core/src/Domain/Contract/ProfessionRepositoryInterface.php`](../../../core/src/Domain/Contract/ProfessionRepositoryInterface.php)
- [`../../../core/src/Domain/Contract/ProfessionOverlayInterface.php`](../../../core/src/Domain/Contract/ProfessionOverlayInterface.php)
