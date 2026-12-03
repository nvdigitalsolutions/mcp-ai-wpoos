# Audit services

## Purpose

HMAC hashing, chain construction, incremental recording, and chain
verification for the audit envelope. Verification stops at the first invalid
entry and reports that sequence, rather than failing at the head.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Support\CanonicalJson`, `Domain\ValueObject\Audit\*`, `Domain\Contract\AuditChainStoreInterface` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `AuditHasher` | `hash()`, `sign()`, `chain()` over canonical v1 payloads |
| `AuditChainService` | Incremental `record()` / `recordEvent()`: next sequence, tail linkage, sign, append |
| `AuditChainVerifier` | Sequence continuity, previous-hash linkage, recomputed HMAC |

## Conventions

- The signed payload excludes `entry_hash` and includes `prev_hash`.
- The first event has a null `prev_hash`; each later event links to the previous `entry_hash`.
- Comparison uses `hash_equals()`; a wrong secret fails at sequence 1.
- The secret is never logged, serialized, or included in the event.
- `AuditChainService` reads the store tail, overwrites any caller-supplied chain fields, and refuses a corrupt tail rather than guessing.
- `record()` is read-then-append: a host with multiple writers must serialise it (transaction or advisory lock).

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Audit/
```

Run from `lib/core/`.

## See Also

- [`../../ValueObject/Audit/README.md`](../../ValueObject/Audit/README.md) — envelope and result
- [`../../../Support/README.md`](../../../Support/README.md) — canonical JSON
