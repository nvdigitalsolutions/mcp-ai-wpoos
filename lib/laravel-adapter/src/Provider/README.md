# Laravel Provider Registration

## Purpose

Registers the core provider clients with the router, so a Laravel host exposes
the same provider surface as the WordPress bridge.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |
| **Optional dependencies** | provider API keys, supplied by the host |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `ProviderRegistrar` | Registers the core clients and their model metadata with `ProviderRouter` |

## Inputs / Outputs / Neighbors

- **Reads from:** settings and API keys through `SettingsStoreInterface`.
- **Writes to:** the router's in-memory registration table — no persisted state.
- **Upstream callers:** `../ServiceProvider/README.md` during boot.
- **Downstream collaborators:** `../../../core/src/Application/Provider/ProviderRouter.php` and `../../../core/src/Infrastructure/Provider/`.

## Conventions

- Registration only — no request handling, no model selection logic.
- One registrar for the package; a host that adds a client registers it here, not in a controller.
- Keys stay in config or the environment; never in this class.
- A provider without a key is simply not registered; the router's fallback decides what happens next.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../../../core/src/Application/README.md`](../../../core/src/Application/README.md) — routing and cascade
- [`../../../core/src/Infrastructure/Provider/README.md`](../../../core/src/Infrastructure/Provider/README.md) — the clients registered here
- [`../ServiceProvider/README.md`](../ServiceProvider/README.md)
