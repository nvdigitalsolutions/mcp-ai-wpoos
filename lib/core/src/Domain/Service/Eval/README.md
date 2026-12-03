# Eval services

## Purpose

Validates a raw eval item and builds an `EvalItem`. The validator collects
field-level errors so an importer can report every problem with an item in one
pass.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain\ValueObject\Eval\EvalItem`, `Domain\Error\ValidationException` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `EvalItemValidator` | Enforce the item envelope: id, input, expected output, split, provenance, unknown keys |

## Conventions

- Provenance is required, with `source`, `source_id`, `created_at`, and a boolean `pii_scrubbed`.
- Source is closed: `langsmith`, `otel`, `chat`, `annotation`, `failure_replay`, `synthetic`.
- Unknown top-level and provenance keys are rejected.
- Errors are keyed by field path (e.g. `provenance.created_at`).

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Eval/
```

Run from `lib/core/`.

## See Also

- [`../../ValueObject/Eval/README.md`](../../ValueObject/Eval/README.md) — item envelope
- [`../../../../../../docs/project/proposals/177-pilot-readiness/week-0-evidence-pack.md`](../../../../../../docs/project/proposals/177-pilot-readiness/week-0-evidence-pack.md) — evidence pack
