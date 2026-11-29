# Forms Idempotency

## Purpose

A canonical fingerprint of a submission that is independent of field order, so
a re-serialized retry is recognised as a replay.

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
| `Fingerprint` | Builds the canonical hash of a normalized submission |

## Inputs / Outputs / Neighbors

- **Reads from:** the normalized fields and the request identity the gate supplies.
- **Writes to:** nothing; the gate stores the fingerprint through `../Port/IdempotencyStore.php`.
- **Upstream callers:** `../Gate/IdempotencyGate.php`.
- **Downstream collaborators:** `../Port/README.md`.

## Conventions

- Field order must not change the hash — that is the entire point of the class.
- Canonicalise before hashing; do not hash a raw request body.
- The same payload must produce the same fingerprint across requests and processes.
- Retention and eviction belong to the store, not to the fingerprint.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml.dist --no-coverage tests/Idempotency/
```

Run from `lib/forms-core/`.

## Also Load

- [`../Gate/README.md`](../Gate/README.md) — the consumer
- [`../Port/README.md`](../Port/README.md) — storage seam
- [`../Payload/README.md`](../Payload/README.md) — normalisation before hashing
