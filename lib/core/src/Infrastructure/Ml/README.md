# Infrastructure / Ml

## Purpose

Concrete classical-ML implementations: the eight estimators, shared numerical
primitives, and the JSON model serializer. Everything here is pure PHP and
depends only on `Domain/Ml` and `Domain/Contract`.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | PHP only |
| **License** | MIT |

## Public Surface

| Folder | Contents |
|---|---|
| `Algorithm/` | `LinearRegression`, `LogisticRegression`, `DecisionTree`, `RandomForest`, `KNearestNeighbors`, `SupportVectorMachine`, `KMeans`, `NaiveBayes` |
| `Explain/` | `Explainer` — native coefficients/importance/centroids or capped permutation fallback |
| `Math/` | `Matrix` (solve/inverse/determinant), `Distance`, `Stats` (including stable sigmoid and log-sum-exp), `SeededRandom` |
| `Serializer/` | `JsonModelSerializer` — schema-versioned, allow-listed, never `unserialize()` |
| `EstimatorFactory.php` | Algorithm allow-list, construction, import/export dispatch |

## Numerical rules

- Randomness goes through `SeededRandom`; no estimator calls `rand()` or
  `mt_rand()`.
- Logistic and naive Bayes paths use the stable sigmoid and log-space
  arithmetic.
- Matrix solving uses partial-pivoted Gauss-Jordan elimination and throws
  `SingularMatrixException`; ridge regularisation is the caller's fallback.
- Bounded inputs: KNN and SVM enforce row ceilings; kernel methods are O(n²).
- Model payloads are JSON arrays only. Object hydration from untrusted input is
  forbidden.

## Estimator contract

All estimators implement `Nvoos\Core\Domain\Contract\EstimatorInterface`:

- `fit(array $samples, array $labels = array()): self`
- `predict(array $samples): array`
- `score(array $samples, array $labels): float`
- `getParams()`, `setParams()`, `isFitted()`

Classifiers additionally implement `ClassifierInterface::predictProba()`;
regressors implement `RegressorInterface::predict(): list<float>`; clusterers
implement `ClustererInterface::getCentroids()` and `getInertia()`.

## See Also

- [`../../Domain/Ml/README.md`](../../Domain/Ml/README.md).
- Proposal 176: `docs/project/proposals/176-classical-ml-engine-gap-analysis-proposal.md`.
