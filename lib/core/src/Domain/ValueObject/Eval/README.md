# Eval value objects

## Purpose

The validated eval item envelope and the dataset/run pins that make a run
comparable: identity, input, expected output, split, provenance, dataset
version, and the run record.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Support\CanonicalJson`, `Domain\Error\ValidationException` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `EvalItem` | Id, input, expected output, split, provenance, metadata, rubric version; `contentHash()` for versioning |
| `DatasetVersion` | Immutable, content-addressed manifest of schema hash plus sorted item hashes |
| `EvalRunRecord` | Dataset tag and hash, prompt version, provider, model, decoding, judge, repetitions, trace id |

## Conventions

- `input` and `expected_output` are non-empty objects; their internal schema is flow-specific.
- `split` is closed: `train`, `dev`, or `holdout`.
- `provenance` is required; an item that cannot name its source is not admissible.
- No I/O; validation lives in the service layer.
- `EvalItem::contentHash()` covers input and expected output only; ids, metadata, and split do not change the identity.
- A `DatasetVersion` recomputes its content hash on construction, so a manifest cannot claim a hash that does not match its items.
- `EvalRunRecord::decoding` is a flat map of scalars and rejects floats, matching the canonical v1 constraint.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Eval/
```

Run from `lib/core/`.

## See Also

- [`../../Service/Eval/README.md`](../../Service/Eval/README.md) — validator, compiler, and versioner
- [`../../../../../../docs/project/proposals/177-pilot-readiness/eval-item.schema.json`](../../../../../../docs/project/proposals/177-pilot-readiness/eval-item.schema.json) — JSON Schema
