# Eval value objects

## Purpose

The validated eval item envelope: identity, input, expected output, split, and
provenance. Flow-specific input and expected-output shapes compose on top of it.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | none |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `EvalItem` | Id, input, expected output, split, provenance, metadata, rubric version |

## Conventions

- `input` and `expected_output` are non-empty objects; their internal schema is flow-specific.
- `split` is closed: `train`, `dev`, or `holdout`.
- `provenance` is required; an item that cannot name its source is not admissible.
- No I/O; validation lives in the service layer.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Eval/
```

Run from `lib/core/`.

## See Also

- [`../../Service/Eval/README.md`](../../Service/Eval/README.md) — validator
- [`../../../../../../docs/project/proposals/177-pilot-readiness/eval-item.schema.json`](../../../../../../docs/project/proposals/177-pilot-readiness/eval-item.schema.json) — JSON Schema
