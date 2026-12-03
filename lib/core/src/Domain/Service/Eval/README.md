# Eval services

## Purpose

Validates a raw eval item and compiles a dataset deterministically. The
validator collects field-level errors so an importer can report every problem
with an item in one pass. The compiler dedupes, stratifies, and splits without
depending on input order, and seals the holdout from training access. The
interval helper reports a pass rate with its uncertainty, so the provider matrix
can avoid declaring a winner from noise.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain\ValueObject\Eval\EvalItem`, `Domain\Error\ValidationException`, `Support\CanonicalJson` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `EvalItemValidator` | Enforce the item envelope: id, input, expected output, split, provenance, unknown keys |
| `EvalDatasetCompiler` | Canonical dedupe with conflict reporting, stratification, seeded split allocation, sealed holdout |
| `DatasetVersioner` | Content-addressed dataset versions; duplicate rejection; `matches()` against a version |
| `WilsonInterval` | Wilson score interval for a binomial pass rate; interval-overlap test |

## Conventions

- Provenance is required, with `source`, `source_id`, `created_at`, and a boolean `pii_scrubbed`.
- Source is closed: `langsmith`, `otel`, `chat`, `annotation`, `failure_replay`, `synthetic`.
- Unknown top-level and provenance keys are rejected.
- Errors are keyed by field path (e.g. `provenance.created_at`).
- Identity is the canonical hash of `input` plus `expected_output`; key order is irrelevant.
- Same input with a different expected output is a **conflict**, reported in `conflict_ids`, never silently dropped.
- Split assignment ranks by `sha256(seed|stratum|item id)`, so the same seed and set produce the same partition in any input order.
- Allocation is largest remainder with a coverage repair: a stratum with at least as many items as non-zero splits appears in every split.
- `trainingSplits()` returns train and dev only; the holdout is sealed.
- Floats are normalised to a round-trippable string before hashing, because canonical v1 JSON rejects them.
- A dataset version is a manifest of sorted item hashes plus a schema hash; the tag is a moving label and the hash is immutable.
- Duplicate items are refused at versioning: the compiler removes exact duplicates first, so a duplicate at this stage is a pipeline bug.
- A pass rate is always reported with its interval; an empty sample returns `[0.0, 1.0]`, not a point estimate of zero confidence.
- Interval overlap means "not distinguishable", not "equal"; the intervals are marginal, not a paired test.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/Eval/
```

Run from `lib/core/`.

## See Also

- [`../../ValueObject/Eval/README.md`](../../ValueObject/Eval/README.md) — item envelope
- [`../../../../../../docs/project/proposals/177-pilot-readiness/week-0-evidence-pack.md`](../../../../../../docs/project/proposals/177-pilot-readiness/week-0-evidence-pack.md) — evidence pack
