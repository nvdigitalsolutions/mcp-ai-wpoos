# Policy services

## Purpose

Loads, validates, and evaluates a policy profile. The evaluator is pure and
deterministic: it reads a normalised subject and resource and returns a
decision, without touching WordPress, a database, or the network.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain\ValueObject\Policy\*`, `CapabilityFlagVocabulary`, `Support\CanonicalJson` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `PolicyProfileLoader` | Parse JSON or a file; collect field-level validation errors |
| `PolicyConditionMatcher` | Resolve `subject.*`, `resource.*`, `action` paths; apply `any`/`none`/`contains`/`in`/`exists` |
| `PolicyEvaluator` | Ascending priority, first match wins, default fallback, deterministic decision id |

## Conventions

- Validation is fail-closed: unknown effect, operator, condition root, duplicate id, or unknown key is an error.
- The loader accepts `metadata` but rejects every other unknown top-level key.
- Evaluation order is priority ascending, with document order as the tie-breaker.
- Capability flags are matched through the shared vocabulary, never by raw string.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Policy/
```

Run from `lib/core/`.

## See Also

- [`../../ValueObject/Policy/README.md`](../../ValueObject/Policy/README.md) — value objects
- [`../../../Support/CanonicalJson.php`](../../../Support/CanonicalJson.php) — canonical v1 subset
