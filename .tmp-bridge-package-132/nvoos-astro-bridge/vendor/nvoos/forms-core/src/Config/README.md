# Forms Config

## Purpose

Validates, once, the plain-array configuration for a single run of the ingress
ladder so every gate can assume its inputs are sane.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/forms-core` Composer package |
| **PHP target** | 7.4+ |
| **Dependencies** | none |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `IngressConfig` | Immutable, validated configuration: origins, caps, windows, proxies, captcha mode, and the idempotency window |

## Inputs / Outputs / Neighbors

- **Reads from:** plain arrays passed by the bridge adapter — nothing else.
- **Writes to:** nothing; the configured object is returned.
- **Upstream callers:** `../Gate/GateLadder.php` and both bridge adapters.
- **Downstream collaborators:** none.

## Conventions

- No settings, options, filters, or environment reads — the adapter decides where values come from.
- Defaults are the shared contract: a product states a different value at construction.
- A product that needs a different *behaviour* is asking for a core change, not a config key.
- Reject unusable input at construction; a gate must never re-validate configuration.
- Immutable after construction.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Config/
```

Run from `lib/forms-core/`.

## Also Load

- [`../../README.md`](../../README.md) — the conformance-table contract
- [`../Gate/README.md`](../Gate/README.md) — the consumers of this config
- [`../Http/README.md`](../Http/README.md)
