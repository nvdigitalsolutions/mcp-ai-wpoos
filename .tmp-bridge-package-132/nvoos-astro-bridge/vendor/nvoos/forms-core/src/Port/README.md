# Forms Ports

## Purpose

The four side-effect seams the ingress ladder needs, so the core stays free of
I/O and each bridge supplies its own implementation.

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
| `Clock` | Supplies "now" so the timestamp gate is a pure function of an injected time |
| `RateLimitStore` | Counts attempts per resolved address and returns retry timing |
| `CaptchaTransport` | Performs the one network call the ladder needs |
| `IdempotencyStore` | Claims a fingerprint and reports whether it was a replay |

## Inputs / Outputs / Neighbors

- **Reads from:** nothing — interfaces only.
- **Writes to:** nothing.
- **Upstream callers:** `../Gate/` (all gates that cannot be pure) and `../Captcha/`.
- **Downstream collaborators:** the bridge adapters that implement these contracts.

## Conventions

- Interfaces only; no implementations and no default behaviours in this folder.
- Every method is host-neutral: no framework types, no request globals.
- The clock is injected so a time-window test never sleeps.
- An adapter that cannot provide a seam omits it; the gate must then fail closed.

## Tests

Ports are exercised through the gate tests that consume them:

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Gate/
```

Run from `lib/forms-core/`.

## Also Load

- [`../Gate/README.md`](../Gate/README.md)
- [`../Captcha/README.md`](../Captcha/README.md)
- [`../Idempotency/README.md`](../Idempotency/README.md)
