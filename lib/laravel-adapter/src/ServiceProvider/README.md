# Laravel Service Provider

## Purpose

The package service provider: binds each core port to its Laravel adapter with
Octane-safe lifetimes and seeds the tool registry before the first request.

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
| `NvoosServiceProvider` | Registers bindings, resolves optional collaborators, and calls the tool registrars |

## Inputs / Outputs / Neighbors

- **Reads from:** the Laravel container, `config/oos.php`, and the readiness manifest.
- **Writes to:** container bindings and the in-memory tool registry.
- **Upstream callers:** Laravel's package discovery; the host may also list it explicitly.
- **Downstream collaborators:** `../Adapter/`, `../Provider/`, `../Tool/`, `../Health/`, and `../../../core/src/`.

## Conventions

- Bindings only; no business logic and no I/O during boot.
- Long-lived services are `singleton` or `scoped` deliberately — Octane keeps singletons across requests.
- Optional collaborators are bound only when their host facility exists; the binding is absent otherwise.
- Tools are registered before the first request, through the manifest first and the catalogue as fallback.
- A host override replaces a binding in its own provider; it never edits this class.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md) — the implementations bound here
- [`../Tool/README.md`](../Tool/README.md) — the registrars called during boot
- [`../Health/README.md`](../Health/README.md)
- [`../../../core/src/Domain/Contract/README.md`](../../../core/src/Domain/Contract/README.md)
