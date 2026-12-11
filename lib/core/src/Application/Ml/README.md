# Application / Ml

## Purpose

The shared ML orchestration service. `MlService` turns a typed
`TrainingRequest`, `PredictionRequest`, or `EvaluationRequest` into a model
artifact, a prediction set, or an evaluation report by coordinating the
domain vocabulary in `Domain/Ml`, the estimators in `Infrastructure/Ml`, and
injected storage, queue, metric, and cache ports.

This folder performs orchestration only: no algorithms, no filesystem access,
and no platform code. It is the single entry point that the WordPress,
Laravel, and any future adapters call.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain/Ml`, `Domain/Contract`, `Infrastructure/Ml` |
| **License** | MIT |

## Public Surface

| Symbol | File | Role |
|---|---|---|
| `MlService` | `MlService.php` | `train()`, `predict()`, `evaluate()`, `listModels()`, `promote()`, `enqueueTraining()`, `jobStatus()` |
| `MlService::TRAIN_HANDLER` | `MlService.php` | Queue handler name (`nvoos.ml.train`) used for async training |
| `MlService::CODE_VERSION` | `MlService.php` | Provenance version stamped on every artifact (`3.1.0`) |
| `ConceptRulerBuilder` | `ConceptRulerBuilder.php` | Builds a `ConceptRuler` from paired positive/negative anchor blocks (block means, L2 normalisation, 5th/95th percentile bounds) |
| `ConceptRulerScorer` | `ConceptRulerScorer.php` | Scores an embedding against a ruler (dot product, quantile calibration, `in_bounds` flag); refuses model/version and dimension mismatches |

The ruler pair is **experimental** (Proposal 198 WS7). It is not wired into
any default path: a host opts in, and the wake-up tool only calls a registered
re-ranker when `enable_semantic_rulers` is on. No handler ships in the plugin,
because anchors and the embedding space are estate-specific.

The constructor accepts one required port (`ModelStoreInterface`) and four
optional ports: a training-data provider, a metric sink, a cache, and a job
queue. Missing ports degrade to the documented defaults (for example,
`jobStatus()` reports the queue status it was given, and metrics are silently
dropped when no sink is injected).

## Inputs / Outputs / Neighbors

- **Reads from:** caller-supplied rows, or the injected training-data provider;
  model artifacts through `ModelStoreInterface`; job state through the queue.
- **Writes to:** model artifacts through `ModelStoreInterface`, promotions
  through the alias resolver, metric samples through the metric sink, and
  training jobs through the queue.
- **Upstream callers:** platform adapters — the WordPress `WP_MCP_AI_ML_Service`
  and the Laravel ML jobs/commands.
- **Downstream collaborators:** `Domain/Ml/Service` (`SplitPolicy`,
  `ResourceGuard`, `BatchPredictor`, `TimeSeriesCrossValidator`,
  `GroupKFold`, `CanonicalJson`), `Domain/Ml/ValueObject`, `Infrastructure/Ml`
  (`EstimatorFactory`, `JsonModelSerializer`), and `Domain/Contract`
  (`EstimatorInterface`, `ModelStoreInterface`, `ModelAliasResolverInterface`).
- **Events fired:** none; async work is a queue job with a typed `JobStatus`.

## Conventions

- Every request object is validated before any fitting or I/O; refusals throw
  the typed exception (`ModelNotFoundException`, `ResourceLimitException`,
  `InvalidTrainingDataException`, `ModelSchemaException`) rather than
  returning an ad-hoc array.
- Budgets are enforced by `ResourceGuard` before fitting, so an over-budget
  request never allocates the training matrix.
- Random splits are overridden to temporal or group splits when a time or
  entity key is present, unless the caller explicitly opts out; the override
  is reported in `TrainingResult` warnings.
- Artifacts are content-addressed and schema-versioned. New fields are
  append-only constructor arguments; `SUPPORTED_SCHEMA_VERSIONS` gates which
  serialised artifacts can be loaded.
- Prediction enforces the fitted feature set exactly (`FeatureSpec::matchesExactly()`)
  and reports typed row errors instead of silently coercing missing values.
- No globals, no `unserialize()`, and no platform constants.

## Tests

```bash
cd lib/core
vendor/bin/phpunit --no-coverage tests/Unit/Application/Ml
```

Unit coverage includes the round trip (`train` → `predict` → `evaluate` →
`promote`), temporal split forcing, budget refusal before fitting, missing
model errors, and exact-feature rejection. The domain collaborators are
covered under `tests/Unit/Domain/Ml/`.

## Also Load

- [`../../Domain/Ml/README.md`](../../Domain/Ml/README.md) — the vocabulary this
  service coordinates.
- [`../../Infrastructure/Ml/README.md`](../../Infrastructure/Ml/README.md) —
  estimators, math, and the JSON serializer.
- [`../../Domain/Contract/README.md`](../../Domain/Contract/README.md) — the
  store, queue, and estimator ports.
- [`../../../../.context/conventions.md`](../../../../.context/conventions.md) —
  naming and style.
- `docs/project/proposals/176-classical-ml-engine-implementation-plan.md` —
  E8 scope and acceptance criteria.

## See Also

- WordPress orchestration: [`addons/pro/includes/ml/README.md`](../../../../../addons/pro/includes/ml/README.md)
- Serializer: `lib/core/src/Infrastructure/Ml/Serializer/JsonModelSerializer.php`
- Store adapter: `lib/wordpress-adapter/src/Adapter/MlModelStore.php`
