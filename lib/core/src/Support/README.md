# Support

## Purpose

Four dependency-free primitives shared by the tool and infrastructure layers:
a strict date bound, an explicit JSON encoding policy, a deterministic
canonical-JSON encoder for signing, and text normalisers.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | none |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `DateBound` | Parses `date_from` / `date_to` by round-trip validation — `2024-13-01` is rejected rather than rolled over to 2025 |
| `Json` | Collapses the `string\|false` result of `json_encode()` into a documented policy, so callers never branch on an almost-always-fatal error |
| `CanonicalJson` | Canonical v1 encoding for signing: sorted keys, no whitespace, arrays in order, floats rejected |
| `Text` | Framework-free approximations of the WordPress text helpers tool ports reach for most; the deliberate deltas are documented in the class |

## Inputs / Outputs / Neighbors

- **Reads from:** function arguments only.
- **Writes to:** nothing.
- **Upstream callers:** `Tool/`, `Infrastructure/`.
- **Downstream collaborators:** none.

## Conventions

- Pure functions and immutable values; no globals, no configuration, no I/O.
- Where behaviour deliberately differs from a WordPress helper, the class documents the delta. Never claim parity that no test pins.
- Keep the surface tiny — a helper earns its place only when at least two tools share it.
- `null` and invalid input are handled explicitly; never silently coerce to a default that changes query semantics.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Support/
```

Run from `lib/core/`.

## Also Load

- [`../Tool/README.md`](../Tool/README.md)
- [`../Domain/ValueObject/`](../Domain/ValueObject/)
- [`../../../../.context/cross-platform-extraction.md`](../../../../.context/cross-platform-extraction.md)
