# Infrastructure / Ml / Explain

## Purpose

Explainability for fitted estimators. `Explainer` prefers the algorithm's
native explanation surface and falls back to capped permutation importance, so
every model can answer "which features drove this behaviour?" without a
third-party dependency.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain/Ml` value objects and `Infrastructure/Ml/Algorithm` |
| **License** | MIT |

## Public Surface

| Symbol | File | Role |
|---|---|---|
| `Explainer` | `Explainer.php` | `explain()` returns an `ExplanationReport` for any fitted estimator |
| `Explainer::MAX_PERMUTATION_FEATURES` | `Explainer.php` | Cap on features scored by permutation (25) |
| `Explainer::DEFAULT_PERMUTATIONS` | `Explainer.php` | Default shuffle repeats per feature (5) |

Native strategies: coefficients (linear/logistic), tree importance (decision
tree/random forest), centroids and cluster sizes (k-means), support-vector
count and kernel (SVM). KNN, Naive Bayes, and any other estimator use
permutation importance when background rows and labels are supplied.

## Inputs / Outputs / Neighbors

- **Reads from:** a fitted `EstimatorInterface`, the fitted `FeatureSpec`, and
  optional background rows/labels for the permutation fallback.
- **Writes to:** nothing; returns an `ExplanationReport` value object.
- **Upstream callers:** `Application/Ml/MlService::predict()` when the caller
  asks for explanations.
- **Downstream collaborators:** `Domain/Ml/ValueObject/ExplanationReport` and
  `Infrastructure/Ml/Math/SeededRandom` (deterministic shuffles).
- **Events fired:** none.

## Conventions

- Feature names always come from the fitted `FeatureSpec`, never from
  positional indices.
- Native importance wins over permutation; permutation is the documented
  fallback, capped at 25 features and 5 permutations per feature.
- When background data is missing the report is still returned, with a
  `explanation_background_missing` warning rather than an exception.
- Importance is absolute magnitude; signed coefficients also carry a
  `direction` field.

## Tests

```bash
cd lib/core
vendor/bin/phpunit --no-coverage tests/Unit/Infrastructure/Ml/Explain
```

Covers coefficients, tree importance, centroids, permutation fallback, the
missing-background path, and the SVM context fields.

## Also Load

- [`../../README.md`](../../README.md) — estimator inventory this folder
  explains.
- [`../../../Domain/Ml/README.md`](../../../Domain/Ml/README.md) — explanation
  report value object and feature specification.
- [`../../../../.context/conventions.md`](../../../../.context/conventions.md) —
  naming and style.
- `docs/project/proposals/176-classical-ml-engine-implementation-plan.md` —
  Epic 4 explainability scope.

## See Also

- Service integration: `lib/core/src/Application/Ml/MlService.php`
- Report shape: `lib/core/src/Domain/Ml/ValueObject/ExplanationReport.php`
