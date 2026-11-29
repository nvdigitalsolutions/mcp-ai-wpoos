# Craft Module

## Purpose

The Craft module that binds each core port to its Craft adapter as a Yii
application component, so the orchestrator can be resolved from the Craft
container.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/craft-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `craftcms/cms` v4 or v5 |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `NvoosModule` | Registers the adapter bindings and exposes the configured core services to the Craft application; bootstrap it in `config/app.php` |

## Inputs / Outputs / Neighbors

- **Reads from:** Craft config and `Craft::parseEnv()` for secrets.
- **Writes to:** the Yii application component container — bindings only, no data.
- **Upstream callers:** the Craft project's `config/app.php`.
- **Downstream collaborators:** `../Adapter/` implementations and `../../../core/src/Domain/Contract/`.

## Conventions

- Wiring only: no business logic, no I/O, no request handling.
- One component definition per contract; the interface key comes from the core, never a local alias.
- Adapters are constructed with Craft services; the module never reaches the database itself.
- Missing optional services must leave their binding absent, not substitute a fake.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml --no-coverage
```

Run from `lib/craft-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md) — the implementations bound here
- [`../../../core/src/Domain/Contract/README.md`](../../../core/src/Domain/Contract/README.md)
- [`../../../core/README.md`](../../../core/README.md) — layer map
