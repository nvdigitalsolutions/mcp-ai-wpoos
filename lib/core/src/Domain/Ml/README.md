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
| `ValueObject/` | `FeatureSpec` (v2: temporal/entity/target keys, nullable features, frozen categories), `ModelArtifact` (schema v1+v2+v3, content hash, calibrator, model card), `MlBudget`, `TrainingRequest`, `PredictionRequest`, `EvaluationRequest`, `TrainingResult`, `PredictionResult`, `EvaluationReport` (ci95, dataset, calibration), `ExplanationReport`, `CalibrationReport`, `DriftReport`, `LeakageReport`, `ModelCard`, `TrainingSet`, `ConceptRuler` (anchor-derived direction, quantile bounds, embedding model/version, anchor hash), `ConceptScore` (calibrated value, raw dot product, in-bounds flag, ruler provenance) |
| `Service/` | `TransformerInterface`, `StandardScaler`, `MinMaxScaler`, `SimpleImputer`, `OneHotEncoder`, `Pipeline`, `TrainTestSplitter`, `CrossValidator`, `TimeSeriesCrossValidator`, `GroupKFold`, `SplitPolicy`, `ResourceGuard`, `BatchPredictor`, `CanonicalJson`, `PlattCalibrator`, `IsotonicCalibrator`, `DriftDetector`, `LeakageDetector`, `RegressionMetrics`, `ClassificationMetrics`, `ClusteringMetrics` |
| `Exception/` | Typed failures for unfitted estimators, singular matrices, invalid training data, unsupported model schemas, and embedding/ruler mismatches (`RulerMismatchException`) |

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
