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
| `ClaimNormalizer` | Map verified claims to a `PolicySubject`; enforce the mapped claims and the token audience |

## Conventions

- Validation is fail-closed: unknown effect, operator, condition root, duplicate id, or unknown key is an error.
- The loader accepts `metadata` but rejects every other unknown top-level key.
- Evaluation order is priority ascending, with document order as the tie-breaker.
- The claim map is configuration: `ClaimNormalizer` takes a purpose → claim-name map, so a deployment with a different namespace changes no code.
- `ClaimNormalizer` expects claims already verified for signature, issuer and expiry. It owns two checks the policy plane cannot infer: the mapped subject claim exists, and the token names this resource as its audience. An absent `aud` is rejected, never treated as "unknown, allow".
- Capability flags are matched through the shared vocabulary, never by raw string.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Policy/
```

Run from `lib/core/`.

## See Also

- [`../../ValueObject/Policy/README.md`](../../ValueObject/Policy/README.md) — value objects
- [`../../../Support/CanonicalJson.php`](../../../Support/CanonicalJson.php) — canonical v1 subset
