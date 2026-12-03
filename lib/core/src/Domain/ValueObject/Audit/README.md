# Audit value objects

## Purpose

The audit event envelope and the verification result. The envelope is what the
chain signs; the result names the first invalid sequence when verification
fails.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain\Error\ValidationException` (from the event parser) |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `AuditEvent` | Schema, sequence, hashes, actor, resource, action, decision, trace, policy, payload hash |
| `AuditVerificationResult` | Valid flag, total, first invalid sequence, reason |

## Conventions

- `schema` is `nvoos.audit.v1`; `hmac_schema_version` starts at 1.
- The signed payload is `toArray()` without `entry_hash`.
- Decisions are `allow`, `deny`, or `require_approval`; risks are `low`, `medium`, `high`, `critical`.
- No I/O and no secret handling; the hasher owns HMAC.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Audit/
```

Run from `lib/core/`.

## See Also

- [`../../Service/Audit/README.md`](../../Service/Audit/README.md) — hasher and verifier
- [`../../../../../../docs/project/proposals/177-pilot-readiness/audit-event.example.json`](../../../../../../docs/project/proposals/177-pilot-readiness/audit-event.example.json) — example envelope
