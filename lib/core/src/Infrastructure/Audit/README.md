# Audit infrastructure

## Purpose

An in-process implementation of `AuditChainStoreInterface`. It exists so the
chain service and the verifier can be exercised without a database, and so a
demo or a single-request chain has somewhere to append.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain\Contract\AuditChainStoreInterface` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `InMemoryAuditChainStore` | Ordered append and tail reads; `all()` returns a copy for assertions |

## Conventions

- Not durable: process exit drops the chain. A host that needs durability
  implements the same port over its own storage.
- `append()` never reorders. The read-then-append atomicity rule lives with the
  port and the service, not here.
- `all()` returns by value, so a test cannot tamper with the store by mutating
  the result.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Audit/
```

Run from `lib/core/`.

## See Also

- [`../../Domain/Service/Audit/README.md`](../../Domain/Service/Audit/README.md) — chain service
- [`../../Domain/Contract/AuditChainStoreInterface.php`](../../Domain/Contract/AuditChainStoreInterface.php) — the port
