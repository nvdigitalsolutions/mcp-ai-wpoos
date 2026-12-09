# Forms HTTP Values

## Purpose

The request snapshot the ladder reads and the verdict it returns — two value
objects that keep the ingress decision framework-free.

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
| `RequestSnapshot` | Method, headers, body, peer address, and parsed carriers for one submission |
| `Verdict` | The ladder's decision — allow, discard, or reject — with reason, HTTP status, and optional redirect |

## Inputs / Outputs / Neighbors

- **Reads from:** constructor arguments only.
- **Writes to:** nothing.
- **Upstream callers:** `../Gate/GateLadder.php` produces verdicts; both bridges consume them.
- **Downstream collaborators:** none.

## Conventions

- No I/O, no globals, no superglobals — the adapter snapshots the request.
- Reasons are product-neutral (`bad_origin`, `rate_limited`, `captcha_failed`, `idempotency_mismatch`, …); each product maps them to its own code.
- A verdict carries everything the renderer needs; the renderer never re-decides.
- Treat an omitted security-relevant field as a failure, not a pass.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Http/
```

Run from `lib/forms-core/`.

## Also Load

- [`../Gate/README.md`](../Gate/README.md)
- [`../Config/README.md`](../Config/README.md)
- [`../../README.md`](../../README.md)
