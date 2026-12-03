# Policy value objects

## Purpose

Immutable shapes for the policy plane: the profile, its rules, the subject the
decision is about, the resource being touched, and the decision itself.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `CapabilityFlagVocabulary` (same package) |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `PolicyProfile` | Version, slug, default effect, ordered rule list |
| `PolicyRule` | Id, priority, effect, condition map, reason, obligations |
| `PolicySubject` | Authenticated flag, roles, scopes, capabilities, verified tenant |
| `PolicyResource` | Type, id, tier, canonical capability flags, connection, tenant scope |
| `PolicyDecision` | Effect, matched rule, reason, obligations, deterministic decision id |

## Conventions

- No I/O and no framework types; the host adapter normalises claims into `PolicySubject`.
- `PolicyResource` normalises capability flags on construction.
- A rule effect is closed: `allow`, `deny`, or `require_approval`.
- A decision id is deterministic for the same policy version and input.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Policy/
```

Run from `lib/core/`.

## See Also

- [`../../Service/Policy/README.md`](../../Service/Policy/README.md) — loader, matcher, evaluator
- [`../../../Support/CanonicalJson.php`](../../../Support/CanonicalJson.php) — stable bytes for the decision id
