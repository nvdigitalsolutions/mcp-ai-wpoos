# Domain / Ml

## Purpose

The classical-ML domain vocabulary: immutable value objects and pure services
for preprocessing, splitting, metrics, and cross-validation. This folder
performs no I/O and knows nothing about WordPress, files, or networks.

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
| `ValueObject/` | `FeatureSpec`, `ModelArtifact`, `TrainingSet`, `EvaluationReport` |
| `Service/` | `TransformerInterface`, `StandardScaler`, `MinMaxScaler`, `SimpleImputer`, `OneHotEncoder`, `Pipeline`, `TrainTestSplitter`, `CrossValidator`, `RegressionMetrics`, `ClassificationMetrics`, `ClusteringMetrics` |
| `Exception/` | Typed failures for unfitted estimators, singular matrices, invalid training data, and unsupported model schemas |

## Boundaries

- **Reads from:** nothing.
- **Writes to:** nothing.
- **Upstream callers:** `Infrastructure/Ml`, platform adapters, Pro ML tools.
- **Downstream collaborators:** `Domain/Contract/EstimatorInterface` and its
  classifier, regressor, and clusterer variants.

## Conventions

- `declare(strict_types=1)` in every file.
- Named-column samples (`array<string, float|int>`), never positional arrays.
- Preprocessing learns on `fit()` and applies on `transform()`; callers must
  fit on train and transform test to avoid leakage.
- Metrics return `null` where a value is undefined (for example ROC-AUC with a
  single class) rather than inventing a number.

## See Also

- [`../../Infrastructure/Ml/README.md`](../../Infrastructure/Ml/README.md) — algorithm implementations.
- [`../../Contract/EstimatorInterface.php`](../../Contract/EstimatorInterface.php).
