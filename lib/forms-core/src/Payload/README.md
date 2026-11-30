# Forms Payload

## Purpose

Structural normalisation of submitted fields before any sink sees them —
carriers dropped, wire keys flattened, values bounded.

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
| `FieldNormalizer` | Drops protocol carriers (`token`, `honeypot`, …), flattens `form_fields[name]` wire keys, rejects non-scalar leaves, and truncates values over the cap |

## Inputs / Outputs / Neighbors

- **Reads from:** the raw field array from `../Http/RequestSnapshot.php`, plus an injected value sanitiser.
- **Writes to:** nothing; a normalised field array is returned.
- **Upstream callers:** the bridge adapter, before dispatch into a form store.
- **Downstream collaborators:** the injected sanitiser (host-supplied) and `../Idempotency/Fingerprint.php`.

## Conventions

- The *structure* lives here; the *sanitiser* is injected. The package never calls a host helper directly.
- Protocol carriers never reach a sink, even when a client sends them as ordinary fields.
- Truncate over-long values rather than rejecting them; a long message is still a message.
- A non-scalar leaf is a failure, not something to stringify.
- Normalisation is deterministic: the same input always produces the same output order.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Payload/
```

Run from `lib/forms-core/`.

## Also Load

- [`../Config/README.md`](../Config/README.md) — caps applied here
- [`../Idempotency/README.md`](../Idempotency/README.md) — hashes the normalized payload
- [`../../README.md`](../../README.md)
