# 176 — Classical ML Engine: Implementation Plan

| Field | Value |
|---|---|
| **Status** | Partially implemented; runtime, service, and governance plan expanded in Part II |
| **Date** | 2026-12-02 |
| **Depends on** | [`176-classical-ml-engine-gap-analysis-proposal.md`](176-classical-ml-engine-gap-analysis-proposal.md) |
| **Research** | [`176-classical-ml-engine-gap-analysis-research.md`](176-classical-ml-engine-gap-analysis-research.md) |
| **Scope** | `lib/core`, `lib/wordpress-adapter`, `lib/laravel-adapter`, Pro addon, harness/eval integration, queue runtime |
| **Target** | 8 classical algorithms + preprocessing + metrics + persistence + 4 tools + shared runtime service + Laravel parity |
| **Explicit non-goals** | Deep learning, AutoML, feature store, Python runtime, collaborative filtering |

---

## 0. How to use this plan

- **Epics map to stacked PRs.** Each epic is independently reviewable once its dependencies are merged.
- **Every task names its file path.** No task is "write the ML code".
- **Acceptance checks are executable.** A task is done when the named command or assertion passes.
- **Nothing begins before its dependency.** The dependency graph in §3 is normative.
- **No new runtime dependency in `lib/core`.** The package stays zero-dependency and `declare(strict_types=1)`.
- **No new PHPStan baseline entries.** New code must pass level 8 clean.

---

## 1. Objectives

1. Provide all eight classical algorithms as tested, reusable estimators in `lib/core`.
2. Give every estimator the same `fit / predict / score` contract so tools, evaluation, and serialisation are generic.
3. Add the missing data-science plumbing: preprocessing, splits, metrics, cross-validation, persistence, versioning.
4. Expose a **minimal** generic tool surface under the existing `data_analytics` toolkit.
5. Migrate the three existing ML-adjacent tools without breaking their response shapes.
6. Wire model quality into the existing harness/eval and artifact lifecycle.
7. Keep the whole feature optional and reversible behind filters.

## 2. Constraints and decisions

| ID | Constraint / decision | Source | Implementation consequence |
|---|---|---|---|
| C1 | `lib/core` is PHP 8.2+ and its autoloader bails below that | `includes/bootstrap/oos-bridge.php:26-40` | ML features are 8.2+ only; tools report unavailability cleanly on 8.1 |
| C2 | Plugin header still declares PHP 8.1 | plugin bootstrap | No parse-time 8.2 syntax in plugin files that load on 8.1; keep Pro tools 8.1-compatible |
| C3 | `lib/core` is the MIT `nvoos/core` package with zero runtime dependencies | `lib/core/composer.json` | Algorithms must not call WordPress or add Composer deps |
| C4 | `lib/core` is gated by PHPStan level 8 | `lib/core/phpstan.neon.dist:6` | Typed signatures, no mixed leakage, no new baseline |
| C5 | Adapters: one file, one WP subsystem, thin wrappers, no business logic | `lib/wordpress-adapter/README.md` | Model store and training-data reads get separate adapters |
| C6 | Tools must return the canonical envelope or `WP_Error` | `CLAUDE.md` / PHPCS sniffs | Never `array( 'success' => false )` |
| C7 | Tools sanitise at entry and escape at exit | `CLAUDE.md` two-gate rule | Every `$arguments[...]` sanitised; every output value escaped |
| C8 | Pro tools are explicitly registered, not auto-discovered | `addons/pro/mcp-ai-wpoos-pro.php:684` | Add entries to `wp_mcp_ai_pro_register_tools()` |
| C9 | Toolkit discovery reads `get_definition()['toolkit']` | `includes/class-wp-mcp-ai-toolkit-registry.php:266-300` | New tools must implement `get_definition()` with `data_analytics` |
| C10 | Model storage decision D2 | Proposal §12 | CPT `wp_mcp_ai_ml_model`, JSON payload, 256 KB practical ceiling |
| C11 | Package boundary decision D9 | Proposal §12 | Keep algorithms in `lib/core`; extract `nvoos/ml` only if scope grows |
| C12 | PHP 8.1 support decision D8 | Proposal §12 | ML is 8.2+, gated, with explicit unavailable reason |

---

## 3. Dependency graph

```mermaid
flowchart TD
    E0[Epic 0<br/>Contracts · Math · Preprocessing · Metrics] --> E1[Epic 1<br/>Estimators]
    E0 --> E4[Epic 4<br/>Evaluation · CV · Explain]
    E1 --> E2[Epic 2<br/>Serialization · Model store]
    E2 --> E3[Epic 3<br/>Pro service · Tools]
    E4 --> E3
    E3 --> E5[Epic 5<br/>Harness · Eval suite · Pilot]
    E3 --> E6[Epic 6<br/>Domain migrations]
    E5 --> E6
    E6 --> E7[Epic 7<br/>Docs · Release]
```

**Critical path:** E0 → E1 → E2 → E3 → E5 → E6 → E7.

**Parallelisable:** within E1, independent estimators can be developed concurrently once E0 lands; E4 can proceed in parallel with E1 after the metric contracts exist.

---

## 4. Epic 0 — Foundation

**Goal:** make everything else boring. No estimator starts until the contract, math, preprocessing, and metrics are merged and tested.

### 0.1 Namespace and folder scaffolding

| Task | File(s) | Notes |
|---|---|---|
| Create `Application/Ml` | `lib/core/src/Application/Ml/README.md` | Document purpose, neighbours, and public surface per folder-README convention |
| Create `Domain/Ml` | `lib/core/src/Domain/Ml/README.md` | Value objects and services; no I/O |
| Create `Infrastructure/Ml` | `lib/core/src/Infrastructure/Ml/README.md` | Algorithms, math, serializer |
| Create Pro ML folder | `addons/pro/includes/ml/README.md` | Adapters and services; WordPress-only |
| Update package maps | `lib/core/src/Domain/README.md`, `lib/core/src/Application/README.md` | Add the new subfolder row and re-derive counts |

**Acceptance:** `composer run docs:check-folder-readmes:lib` passes.

### 0.2 Estimator contracts

Files:

```
lib/core/src/Domain/Contract/EstimatorInterface.php
lib/core/src/Domain/Contract/ClassifierInterface.php
lib/core/src/Domain/Contract/RegressorInterface.php
lib/core/src/Domain/Contract/ClustererInterface.php
```

```php
interface EstimatorInterface
{
    /** @param list<array<string,float|int>> $samples */
    public function fit(array $samples, array $labels = array()): self;

    /** @param list<array<string,float|int>> $samples @return list<int|float|string> */
    public function predict(array $samples): array;

    public function score(array $samples, array $labels): float;

    /** @return array<string,mixed> */
    public function get_params(): array;

    /** @param array<string,mixed> $params */
    public function set_params(array $params): self;

    public function is_fitted(): bool;
}
```

```php
interface ClassifierInterface extends EstimatorInterface
{
    /** @return list<array<string,float>> */
    public function predict_proba(array $samples): array;
}

interface RegressorInterface extends EstimatorInterface
{
    /** @return list<float> */
    public function predict(array $samples): array;
}

interface ClustererInterface extends EstimatorInterface
{
    /** @return list<int> */
    public function predict(array $samples): array;

    /** @return list<array<string,float>> */
    public function get_centroids(): array;

    public function get_inertia(): float;
}
```

**Design rules:**
- Named-column samples (`array<string, float|int>`) rather than positional arrays, so feature order cannot drift between fit and predict.
- `score()` for regressors returns R²; for classifiers returns accuracy; for clusterers throws `LogicException` (use metrics instead).
- `fit()` returns `self` for chaining.
- `predict()` before `fit()` throws `EstimatorNotFittedException`.

### 0.3 Value objects and typed errors

```
lib/core/src/Domain/Ml/ValueObject/TrainingSet.php
lib/core/src/Domain/Ml/ValueObject/FeatureSpec.php
lib/core/src/Domain/Ml/ValueObject/Prediction.php
lib/core/src/Domain/Ml/ValueObject/ModelArtifact.php
lib/core/src/Domain/Ml/ValueObject/EvaluationReport.php
lib/core/src/Domain/Ml/Exception/EstimatorNotFittedException.php
lib/core/src/Domain/Ml/Exception/SingularMatrixException.php
lib/core/src/Domain/Ml/Exception/InvalidTrainingDataException.php
lib/core/src/Domain/Ml/Exception/ModelSchemaException.php
```

`ModelArtifact` fields:

| Field | Type | Purpose |
|---|---|---|
| `id` | string | Store identifier |
| `algorithm` | string | Estimator key (`logistic_regression`) |
| `version` | int | Monotonic per model |
| `params` | array | Hyperparameters |
| `seed` | ?int | Reproducibility |
| `feature_spec` | FeatureSpec | Names, types, scaling |
| `metrics` | array | Evaluation summary |
| `schema_version` | int | Serialization compatibility |
| `payload` | array | Estimator state |
| `created_at` | string | ISO 8601 |

### 0.4 Domain ports

```
lib/core/src/Domain/Contract/ModelStoreInterface.php
lib/core/src/Domain/Contract/TrainingDataProviderInterface.php
lib/core/src/Domain/Contract/MetricSinkInterface.php
```

```php
interface ModelStoreInterface
{
    public function save(ModelArtifact $artifact): ModelArtifact;
    public function load(string $id): ?ModelArtifact;
    /** @return list<ModelArtifact> */
    public function list(string $algorithm = '', int $limit = 50): array;
    public function promote(string $id, string $alias): ModelArtifact;
    public function delete(string $id): bool;
}

interface TrainingDataProviderInterface
{
    public function get_feature_spec(): FeatureSpec;
    /** @return list<array<string,mixed>> */
    public function get_rows(int $limit = 10000, ?string $since = null): array;
}
```

**Rule:** `lib/core` never talks to `$wpdb`, options, or CPTs. The store and data providers are ports; adapters implement them.

### 0.5 Math primitives

```
lib/core/src/Infrastructure/Ml/Math/Matrix.php
lib/core/src/Infrastructure/Ml/Math/Distance.php
lib/core/src/Infrastructure/Ml/Math/Stats.php
lib/core/src/Infrastructure/Ml/Math/SeededRandom.php
```

Required operations:

| Class | Methods |
|---|---|
| `Matrix` | `multiply`, `transpose`, `add`, `scale`, `solve` (Gauss-Jordan with partial pivoting), `inverse`, `determinant`, `is_square` |
| `Distance` | `euclidean`, `squared_euclidean`, `manhattan`, `cosine`, `minkowski` |
| `Stats` | `mean`, `variance`, `stddev`, `quantile`, `median`, `sigmoid`, `log_sum_exp`, `softmax` |
| `SeededRandom` | `int`, `float`, `shuffle`, `sample_indices`, `choice`; deterministic for a given seed |

Numerical rules:
- `sigmoid()` branches on the sign of `z` to avoid overflow.
- `log_sum_exp()` subtracts the max before exponentiation.
- `Matrix::solve()` throws `SingularMatrixException`; callers may add a ridge term.
- All loops have explicit bounds; no recursion without a depth limit.

### 0.6 Preprocessing

```
lib/core/src/Domain/Ml/Service/Preprocessor.php
lib/core/src/Domain/Ml/Service/StandardScaler.php
lib/core/src/Domain/Ml/Service/MinMaxScaler.php
lib/core/src/Domain/Ml/Service/OneHotEncoder.php
lib/core/src/Domain/Ml/Service/SimpleImputer.php
lib/core/src/Domain/Ml/Service/Pipeline.php
```

Rules:
- `fit()` learns statistics/ categories; `transform()` applies them.
- `fit_transform()` is allowed only as a convenience; the pipeline must expose separate steps so callers can fit on train and transform test.
- Imputation strategies: `mean`, `median`, `most_frequent`, `constant`.
- One-hot encoder stores the training categories and maps unknown categories to a designated column or zeros; document the choice.
- `Pipeline` composes `transform` steps plus one final estimator; `fit`, `predict`, and `score` delegate.

### 0.7 Splits

```
lib/core/src/Domain/Ml/Service/TrainTestSplitter.php
lib/core/src/Domain/Ml/Service/CrossValidator.php
```

| Splitter | Signature | Use |
|---|---|---|
| Random | `split(array $rows, float $test_size = 0.2, ?int $seed = null)` | Cross-sectional data |
| Stratified | `split(array $rows, string $label_key, float $test_size = 0.2, ?int $seed = null)` | Imbalanced classification |
| Temporal | `split(array $rows, string $time_key, float $test_size = 0.2)` | Forecasts and any time-ordered data |

**Default policy:** temporal split for anything with a timestamp; stratified for classification with imbalance; random otherwise. The splitter used must be recorded in `EvaluationReport`.

### 0.8 Metrics

```
lib/core/src/Domain/Ml/Service/RegressionMetrics.php
lib/core/src/Domain/Ml/Service/ClassificationMetrics.php
lib/core/src/Domain/Ml/Service/ClusteringMetrics.php
```

| Family | Metrics |
|---|---|
| Regression | MAE, MSE, RMSE, R², MAPE (with zero guard) |
| Classification | Accuracy, precision, recall, F1 (binary + macro), confusion matrix, ROC-AUC, PR-AUC, log loss |
| Clustering | Inertia (WCSS), silhouette (mean and per-sample) |

Edge cases:
- ROC-AUC for a single class returns `null` with a warning, not `0` or `1`.
- MAPE returns `null` when any actual is zero.
- Precision/recall return 0 when the denominator is 0; document it.
- Silhouette requires `2 <= k < n`; otherwise return `null`.

### 0.9 Golden fixtures

```
lib/core/tests/Support/Fixtures.php
lib/core/tests/Fixtures/ml/*.json
```

- Fixtures are precomputed offline and committed as JSON. **No Python runtime in CI.**
- Each fixture records: input rows, expected output, tolerance, and the reference implementation/version used to generate it.
- Use `assertEqualsWithDelta()` for floats (PHPUnit manual).

### Epic 0 acceptance

```bash
cd lib/core
composer lint
composer test
```

Plus `composer run docs:check-folder-readmes:lib` from the plugin root. No new PHPStan baseline lines.

---

## 5. Epic 1 — Estimators

**Implementation order:** Linear → KMeans → KNN → Naive Bayes → Logistic → Decision Tree → Random Forest → SVM.

Rationale: each step reuses the previous step's math and tests; the hardest numerical work (SVM) lands last, after the contract and metrics are proven.

### 5.1 Shared estimator rules

- Constructor takes a params array; `get_params()` returns it; `set_params()` validates keys.
- `fit()` validates: non-empty rows, consistent feature keys, enough rows, finite values after imputation.
- `predict()` validates the feature set against the fitted `FeatureSpec`.
- Every estimator stores `is_fitted` and the seed used.
- No estimator calls `rand()`/`mt_rand()`; all randomness goes through `SeededRandom`.
- No estimator writes logs; warnings are returned in the evaluation report or thrown as typed exceptions.

### 5.2 Linear regression

File: `lib/core/src/Infrastructure/Ml/Algorithm/LinearRegression.php`

| Param | Default | Notes |
|---|---|---|
| `fit_intercept` | `true` | Centering before solve |
| `ridge_lambda` | `0.0` | Adds λI to the normal equations |
| `solver` | `normal_equation` | Fallback to gradient descent on singular matrices |

Implementation notes:
- Solve `(XᵀX + λI)β = Xᵀy` with `Matrix::solve()`.
- Compute residuals, residual standard error, and R².
- Prediction interval helper uses centred `Sxx = Σ(x − x̄)²`, not `Σx²` (fixes the existing `revenue_forecast` defect).
- Guard `n <= p + 1` and `n < 3` for interval output.
- Multivariate support is required; univariate is a special case.

Tests:
- `LinearRegressionTest`: exact recovery on `y = 3x + 2`; ridge shrinks coefficients; singular matrix throws; prediction interval covers a known fixture.
- Golden fixture from a reference OLS implementation.

### 5.3 K-means

File: `lib/core/src/Infrastructure/Ml/Algorithm/KMeans.php`

| Param | Default | Notes |
|---|---|---|
| `k` | required | Must be `>= 2` and `<= n` |
| `init` | `kmeans++` | `random` allowed for tests |
| `n_init` | `10` | Best inertia wins |
| `max_iter` | `300` | Per restart |
| `tolerance` | `1e-4` | Centroid movement |
| `seed` | `null` | Deterministic when set |

Implementation notes:
- k-means++ seeding: choose first centroid uniformly, then sample proportional to squared distance.
- Multiple restarts; keep the lowest inertia.
- Empty cluster: reseed to the point farthest from its centroid.
- Update step indexes points by assignment array, not `array_search()` per point (avoids the existing O(n²) path).
- Standardise features by default via the pipeline; do not hardcode min-max inside the estimator.
- Expose `get_centroids()` and `get_inertia()`.
- `ClusteringMetrics::silhouette()` is separate; the estimator does not compute it on every fit.

Tests:
- Recovers three well-separated Gaussian blobs.
- Same seed produces identical assignments.
- Inertia is non-increasing across iterations for a fixed restart.
- k-means++ beats random init on a fixture where random init is known to fail.
- `k > n` throws `InvalidTrainingDataException`.

### 5.4 K-nearest neighbours

File: `lib/core/src/Infrastructure/Ml/Algorithm/KNearestNeighbors.php`

| Param | Default | Notes |
|---|---|---|
| `k` | `5` | Clamped to `n` |
| `metric` | `euclidean` | `euclidean`, `manhattan`, `cosine` |
| `weights` | `uniform` | `distance` supported |

Implementation notes:
- Store the training matrix; predict by scanning (documented O(n·d) per query).
- Tie policy: lowest class label wins; document it.
- Require scaled features; the pipeline is responsible.
- Cap `n` and `d` with configurable ceilings; throw a typed exception above the cap rather than timing out.

Tests:
- Separates two clusters; `k=1` reproduces training labels on a trivial set; distance weighting changes a known prediction; metric validation.

### 5.5 Naive Bayes

File: `lib/core/src/Infrastructure/Ml/Algorithm/NaiveBayes.php`

| Param | Default | Notes |
|---|---|---|
| `variant` | `gaussian` | `gaussian` or `multinomial` |
| `alpha` | `1.0` | Laplace/Lidstone smoothing |
| `priors` | `null` | Learned from class frequencies by default |

Implementation notes:
- Gaussian: per-class mean and variance with a variance floor (`1e-9`).
- Multinomial: token counts, `alpha` smoothing, log-space scoring.
- `predict_proba()` uses `log_sum_exp()` for the denominator.
- Handle unseen categories/tokens via smoothing, not errors.

Tests:
- Probabilities sum to 1 within tolerance.
- A separable two-class fixture is classified correctly.
- Zero-variance feature does not produce `NAN`/`INF`.
- Unseen token is handled by smoothing.

### 5.6 Logistic regression

File: `lib/core/src/Infrastructure/Ml/Algorithm/LogisticRegression.php`

| Param | Default | Notes |
|---|---|---|
| `solver` | `irls` | `irls` or `gd` |
| `learning_rate` | `0.1` | GD only |
| `max_iter` | `500` | Both |
| `tolerance` | `1e-6` | Convergence |
| `l2` | `0.0` | Ridge on coefficients |
| `class_weight` | `null` | `balanced` supported |
| `fit_intercept` | `true` | |

Implementation notes:
- IRLS is Newton-Raphson on the log-likelihood; solve the weighted system with `Matrix::solve()` (Cholesky or pivoted Gaussian elimination).
- Add `l2` to the diagonal for stability and to handle separation.
- Detect perfect separation: stop with a warning and the last finite coefficients.
- Stable sigmoid; compute log loss in log-space.
- Binary only in v1; multiclass is one-vs-rest in a later phase.
- `predict_proba()` returns `[p0, p1]`; `predict()` thresholds at 0.5 by default, configurable.

Tests:
- Recovers known coefficients on a synthetic logistic fixture.
- Separates two moons; probabilities sum to 1; class weights change the decision boundary as expected; separation produces a warning, not `NAN`.
- Golden fixture from a reference implementation.

### 5.7 Decision tree

File: `lib/core/src/Infrastructure/Ml/Algorithm/DecisionTree.php`

| Param | Default | Notes |
|---|---|---|
| `criterion` | `gini` | `gini` or `entropy` |
| `max_depth` | `10` | Depth limit |
| `min_samples_split` | `2` | |
| `min_samples_leaf` | `1` | |
| `max_features` | `null` | `sqrt`, `log2`, or int |

Implementation notes:
- CART-style greedy split search over candidate thresholds.
- Numeric features only in v1; categorical features are one-hot encoded upstream.
- Store the tree as nested arrays for JSON serialisation.
- Feature importance = weighted impurity decrease.
- Missing values are imputed upstream; the tree does not split on missing.

Tests:
- Learns a known XOR-like rule with sufficient depth; respects `max_depth`; importance sums to 1; serialises and restores identically.

### 5.8 Random forest

File: `lib/core/src/Infrastructure/Ml/Algorithm/RandomForest.php`

| Param | Default | Notes |
|---|---|---|
| `n_estimators` | `100` | Cap configurable |
| `max_depth` | `10` | Per tree |
| `max_features` | `sqrt` | Per split |
| `bootstrap` | `true` | |
| `seed` | `null` | Deterministic when set |

Implementation notes:
- Bagging with `SeededRandom`; each tree sees a bootstrap sample.
- Feature subsampling at each split.
- OOB score when `bootstrap=true`.
- Aggregate importances across trees; normalise.
- Serialisation size is a real constraint: store compact node arrays and document the ceiling.

Tests:
- Beats a single tree on a noisy fixture; OOB score is finite; same seed produces identical forest; importances sum to 1; serialised size under the documented cap.

### 5.9 Support vector machine

File: `lib/core/src/Infrastructure/Ml/Algorithm/SupportVectorMachine.php`

| Param | Default | Notes |
|---|---|---|
| `kernel` | `linear` | `linear` or `rbf` |
| `C` | `1.0` | Regularisation |
| `gamma` | `scale` | RBF only |
| `max_iter` | `1000` | |
| `tolerance` | `1e-4` | KKT violation tolerance |

Implementation notes:
- v1: linear SVM via subgradient descent (simple, predictable) or SMO; choose one and document it. Recommended: SMO for linear, with a clear iteration cap.
- RBF kernel matrix is O(n²); enforce a row ceiling (e.g. 5,000) and throw above it.
- Standardise features upstream.
- Binary only in v1; one-vs-rest for multiclass in a later phase.
- Probability output is not native; use Platt scaling only when `predict_proba` is requested and enough data exists.

Tests:
- Separates a linearly separable fixture; respects `C` on an overlapping fixture; RBF handles a circle fixture; iteration cap returns a warning; row ceiling throws.

### Epic 1 acceptance

- Each estimator has a unit test file under `lib/core/tests/Unit/Infrastructure/Ml/Algorithm/`.
- Golden fixtures pass within tolerance.
- `composer lint` (level 8) and `composer test` pass.
- No estimator uses unseeded randomness.
- No estimator calls WordPress.

---

## 6. Epic 2 — Serialization and model store

### 6.1 Serializer

File: `lib/core/src/Infrastructure/Ml/Serializer/JsonModelSerializer.php`

Rules:
- JSON only. **Never `unserialize()`** (OWASP deserialization guidance).
- Payload includes `schema_version`, `algorithm`, and `params`.
- Deserialization validates:
  - schema version is known;
  - algorithm is in the allow-list;
  - required keys exist and have the expected types;
  - payload size is under the cap.
- Unknown fields are rejected, not ignored, for the model payload.
- Errors throw `ModelSchemaException` with a stable code.

### 6.2 WordPress adapter

File: `lib/wordpress-adapter/src/Adapter/MlModelStore.php`

Decision D2: CPT `wp_mcp_ai_ml_model`.

| Storage | Key | Notes |
|---|---|---|
| Post type | `wp_mcp_ai_ml_model` | Not public, not searchable, capability-gated |
| Title | model name | Human label |
| Content | JSON payload | Serializer output; 256 KB practical ceiling |
| Meta `_ml_algorithm` | string | Indexed lookup key |
| Meta `_ml_version` | int | Monotonic per name |
| Meta `_ml_params` | array | Hyperparameters |
| Meta `_ml_metrics` | array | Evaluation summary |
| Meta `_ml_seed` | int | Reproducibility |
| Meta `_ml_aliases` | array | e.g. `candidate`, `champion` |
| Meta `_ml_schema_version` | int | Serialization compatibility |

Rules:
- `save()` creates a new version; never overwrites a promoted version.
- `promote()` moves an alias; the previous holder loses it.
- `delete()` refuses to delete the current `champion` unless forced.
- Reads verify the schema and algorithm allow-list before returning.
- All writes require `manage_options`.

### 6.3 Tests

- Round-trip: train → serialize → deserialize → predict produces identical output.
- Tampered payload (unknown algorithm, bad schema) throws `ModelSchemaException`.
- Version increments; alias promotion is atomic; champion deletion is refused.
- Oversized payload is rejected with a clear error.

---

## 7. Epic 3 — Pro service and tool surface

### 7.1 Service

File: `addons/pro/includes/ml/class-wp-mcp-ai-ml-service.php`

Responsibilities:
- Resolve the store and data provider.
- Validate the algorithm against an allow-list.
- Run the pipeline: load rows → split → preprocess → fit → evaluate → persist.
- Return an `EvaluationReport`-shaped array.
- Enforce caps: rows, features, estimators, runtime.

### 7.2 Training-data composition

Files:

```
addons/pro/includes/ml/class-wp-mcp-ai-ml-training-data-provider.php
addons/pro/includes/ml/providers/class-wp-mcp-ai-ml-woocommerce-provider.php
addons/pro/includes/ml/providers/class-wp-mcp-ai-ml-crm-provider.php
addons/pro/includes/ml/providers/class-wp-mcp-ai-ml-metrics-provider.php
```

Rules:
- One provider per source; the composer selects by `source` argument.
- Providers are read-only and return rows plus a `FeatureSpec`.
- No provider writes to the source.
- PII: providers exclude raw email/phone/name by default; aggregate or hash where a model needs identity.

### 7.3 Tools

| Tool slug | Capability | Type | Purpose |
|---|---|---|---|
| `ml_train` | `manage_options` | write | Train, evaluate, persist |
| `ml_predict` | `manage_options` | read | Load a model and predict rows |
| `ml_evaluate` | `manage_options` | read | Score an existing model on a holdout |
| `ml_list_models` | `manage_options` | read | List versions, aliases, metrics |

**Why `manage_options` for predict?** Models encode business-sensitive patterns and the tool can return per-row scores. Relax to `edit_posts` only after a capability review.

Each tool implements:

```php
get_slug()
get_name()
get_description()
get_parameters_schema()
get_required_capability()
get_capability_flags()
get_usage_guidance()
get_definition()          // MUST include 'toolkit' => 'data_analytics'
is_available()
get_unavailable_reason()
execute( array $arguments = array(), array $context = array() )
```

Mirror `WP_MCP_AI_Tool_Churn_Prediction` for method shape. Note that the interface (`includes/interfaces/interface-wp-mcp-ai-tool.php`) does not require `get_definition()`; add it explicitly so toolkit discovery works.

### 7.4 Response envelope

Success:

```php
return array(
    'success'    => true,
    'model'      => array( 'id' => ..., 'algorithm' => ..., 'version' => ... ),
    'metrics'    => array( 'r2' => ..., 'rmse' => ... ),
    'predictions'=> array( ... ),
    'warnings'   => array(),
);
```

Failure: `WP_Error` with a stable code. Never `array( 'success' => false )`.

### 7.5 Registration

1. Add the four class entries to `wp_mcp_ai_pro_register_tools()` in `addons/pro/mcp-ai-wpoos-pro.php`.
2. Add slugs to `includes/toolkit-metadata-mapping.php` under **DATA & ANALYTICS**.
3. Confirm `get_toolkit_tools( 'data_analytics' )` includes them.
4. Reuse `enable_analytics_toolkit` as the gate; add a narrower `wp_mcp_ai_ml_enabled` filter for staged rollout.

### 7.6 Settings

- If no new UI is needed, do nothing beyond the existing analytics toolkit toggle.
- If a model-management screen is added, use the existing analytics settings page or a Pro module (`WP_MCP_AI_Pro_Module_Registry::add_module`), **not** a new top-level toolkit.

### 7.7 Tests

- `addons/pro/tests/test-ml-tools.php` (follow the flat Pro test convention).
- Capability denial, unavailable reason on PHP 8.1, schema validation, canonical envelope, sanitisation.
- Registration test: tool appears in the registry and in `data_analytics`.

---

## 8. Epic 4 — Evaluation and explainability

### 8.1 Cross-validation

File: `lib/core/src/Domain/Ml/Service/CrossValidator.php`

- k-fold (default 5), stratified variant, and temporal variant.
- Returns per-fold metrics plus mean and standard deviation.
- Guards: `k >= 2`, each fold non-empty, labels present for supervised tasks.

### 8.2 Evaluation report

```php
array(
    'algorithm'   => 'logistic_regression',
    'split'       => array( 'policy' => 'stratified', 'test_size' => 0.2, 'seed' => 42 ),
    'metrics'     => array( 'accuracy' => 0.91, 'precision' => 0.88, 'recall' => 0.84, 'f1' => 0.86, 'roc_auc' => 0.93 ),
    'confusion'   => array( 'tp' => 84, 'fp' => 12, 'tn' => 88, 'fn' => 16 ),
    'baseline'    => array( 'accuracy' => 0.62 ),
    'warnings'    => array( 'class_imbalance' => true ),
);
```

### 8.3 Explainability

| Model | Output |
|---|---|
| Linear / logistic | Coefficients with sign and magnitude |
| Decision tree | Split path and feature importance |
| Random forest | Aggregated feature importance; optional per-tree variance |
| KNN | Nearest neighbours and distances |
| Naive Bayes | Per-class log-likelihood contributions |
| SVM | Support vector count and kernel parameters (no native importance) |
| K-means | Centroid coordinates and cluster sizes |

Permutation importance is the generic fallback for models without native importance; cap the number of permutations.

---

## 9. Epic 5 — Harness and eval integration

### 9.1 Eval suite

File: `addons/pro/includes/ml/class-wp-mcp-ai-ml-eval-suite.php`

- Register on `wp_mcp_ai_register_eval_suites` with slug `ml-model-quality`.
- Artifact type: `ml_model`.
- Cases: labelled holdout rows; pass criterion from the model's target metric.
- Summary: map `pass_rate`, `error_rate`, `abstention_rate` so `WP_MCP_AI_Eval_Run_Store` and `WP_MCP_AI_Eval_Regression_Detector` work unchanged.

### 9.2 Promotion

Use the existing artifact lifecycle:

1. Train → artifact with alias `candidate`.
2. Shadow: score against the incumbent on the same holdout.
3. Admission gate: structural validity, PII scan, marginal gain.
4. Verification gate: regression detector on eval history.
5. Deploy: promote alias `champion`.
6. Learning log: record training data window, metrics, seed, and approver.

Do **not** add a parallel deployment system.

### 9.3 Learned tool scorer pilot

- Hook: `wp_mcp_ai_harness_tool_score`.
- Algorithm: logistic regression.
- Features: capability flags, task class, historical acceptance rate, risk level, latency bucket, context length.
- Labels: `WP_MCP_AI_Tool_Chain_Acceptance_Tracker` and eval outcomes.
- Guardrail: heuristic remains the fallback; feature-flag the learned path; require admission-gate marginal gain before enabling.
- Success criterion: beats the heuristic on a held-out window without increasing harmful selections.

### 9.4 Drift

- Write prediction distribution and realised metrics to `WP_MCP_AI_Metric_Event_Store`.
- Monitor in order: schema/null checks → prediction distribution → realised performance → feature drift.
- Alert through the existing regression detector; do not add a new alert transport.

---

## 10. Epic 6 — Domain migrations

| Tool | Current | Migration | Compatibility |
|---|---|---|---|
| `customer_segmentation_ml` | Inline K-means | `KMeans` with k-means++, restarts, inertia, silhouette | Keep response keys; add `inertia`, `silhouette`, `seed` |
| `revenue_forecast` | Inline OLS | `LinearRegression` + metrics + correct interval | Keep `forecast` shape; add `r2`, `rmse`, `mae`; fix `Sxx` |
| `churn_prediction` | Weighted scorecard | `LogisticRegression` with scorecard fallback | Keep `churn_risk_score`; add `churn_probability`, `model_id` |
| `inventory_forecast` | Deterministic formula | Regression with seasonal features (Phase 2) | Keep existing fields; add `model_based` block behind a flag |

Migration rules:
- Legacy path remains available behind a filter during one release.
- New fields are additive; no renames.
- Deprecation notices in `get_usage_guidance()` and tool docs.
- Each migration has a golden test comparing legacy and new output on a fixture where they should agree.

---

## 11. Epic 7 — Documentation and release

- Folder READMEs for every new `lib/core` and Pro folder.
- Update `lib/core/src/Domain/README.md` and `Application/README.md` subfolder tables and counts.
- Update `lib/wordpress-adapter/README.md` adapter table.
- Update `docs/tool-reference.md` for the four tools.
- Add a short operator guide: enabling, training, evaluating, promoting, rolling back.
- Release note: feature is optional, PHP 8.2+, gated by `enable_analytics_toolkit` and `wp_mcp_ai_ml_enabled`.
- Run `composer run docs:check-folder-readmes:lib` and the full plugin docs checks.

---

## 12. Testing plan

| Level | Location | What |
|---|---|---|
| Unit — math | `lib/core/tests/Unit/Infrastructure/Ml/Math/` | Matrix solve/inverse, distances, log-sum-exp, seeded RNG |
| Unit — metrics | `lib/core/tests/Unit/Domain/Ml/Service/` | Every metric, including edge cases |
| Unit — estimators | `lib/core/tests/Unit/Infrastructure/Ml/Algorithm/` | Fit/predict/score on synthetic data |
| Golden | `lib/core/tests/Unit/...` + `tests/Fixtures/ml/*.json` | Reference outputs within tolerance |
| Property | same | Probabilities sum to 1; inertia non-increasing; scaler moments |
| Integration | `lib/core/tests/Integration/` | Pipeline + splitter + metrics end to end |
| Adapter | `lib/wordpress-adapter/tests/` (or plugin integration suite) | CPT round-trip, capabilities, schema rejection |
| Pro tools | `addons/pro/tests/test-ml-tools.php` | Envelope, sanitisation, capability, unavailable path |
| Performance | `lib/core/tests/Integration/` | 1k/10k rows; soft budgets documented |
| Security | Pro + adapter tests | No `unserialize`, allow-listed algorithms, capability gates |

Tolerance policy:
- Coefficients and probabilities: `assertEqualsWithDelta(..., 1e-6)`.
- Metrics: relative tolerance `1e-4` or absolute `1e-6`, whichever is larger.
- Never assert exact float equality.

Determinism policy:
- Every randomised estimator test runs twice with the same seed and asserts identical output.
- One test runs with a different seed and asserts the output is still valid (not necessarily identical).

---

## 13. CI gates

| Gate | Command | Blocking |
|---|---|---|
| `lib/core` static analysis | `cd lib/core && composer lint` | Yes |
| `lib/core` level 8 | `cd lib/core && composer lint:level8` | Yes |
| `lib/core` tests | `cd lib/core && composer test` | Yes |
| Plugin PHP lint | `composer run lint` | Yes |
| Plugin tests | `composer run test` (Docker) | Yes |
| Folder READMEs | `composer run docs:check-folder-readmes:lib` | Yes |
| JS lint | `npm run lint:js` | Only if JS changed |

**Baseline policy:** new code must not add entries to `lib/core/phpstan-baseline.neon`. If a finding is a false positive, add a narrowly scoped `@phpstan-ignore` with a reason, not a baseline entry.

---

## 14. Rollout plan

| Stage | What ships | Gate |
|---|---|---|
| 1 | Engine + tests only; no tools registered | `lib/core` CI green |
| 2 | Adapters + store; tools registered but `is_available()` false unless `wp_mcp_ai_ml_enabled` | Adapter tests green |
| 3 | Tools enabled for `manage_options`; legacy tools untouched | Pro tests green |
| 4 | Domain migrations behind per-tool filters | Golden parity tests green |
| 5 | Harness eval suite + learned scorer pilot | Held-out improvement proven |
| 6 | Default-on for new installs; legacy fallback retained one release | Release note |

Rollback:
- Disable `wp_mcp_ai_ml_enabled` → tools report unavailable; legacy paths remain.
- Model versions are immutable; promote the previous `champion`.
- No schema migration is destructive; the CPT can be ignored without data loss.

---

## 15. Estimates

Indicative for one engineer familiar with the codebase. Multiply by 1.3 for review/CI overhead.

| Epic | Effort | Depends on |
|---|---|---|
| 0 — Foundation | 8–10 days | — |
| 1 — Estimators | 12–15 days | 0 |
| 2 — Serialization + store | 5–7 days | 1 |
| 3 — Pro service + tools | 6–8 days | 2, 4 |
| 4 — Evaluation + explainability | 5–7 days | 0 |
| 5 — Harness + pilot | 5–7 days | 3 |
| 6 — Domain migrations | 5–8 days | 3, 5 |
| 7 — Docs + release | 2–3 days | 6 |
| **Total** | **48–65 days (~10–13 weeks)** | |

A reduced v1 (linear, logistic, KMeans, KNN, NB + metrics + store + two tools) is roughly 6–7 weeks and still covers the highest-value surfaces (churn, segmentation, forecast, tool scorer).

---

## 16. Definition of done

- [ ] All eight estimators implement the shared contract and pass unit + golden tests.
- [ ] No estimator uses unseeded randomness or WordPress APIs.
- [ ] Metrics cover regression, classification, and clustering with documented edge cases.
- [ ] Preprocessing fits on train only; temporal splits are the default for time series.
- [ ] `JsonModelSerializer` rejects unknown schema/algorithm and never calls `unserialize`.
- [ ] CPT model store round-trips, versions, and promotes aliases.
- [ ] Four tools are registered, tagged `data_analytics`, capability-gated, and return canonical envelopes.
- [ ] `customer_segmentation_ml`, `revenue_forecast`, and `churn_prediction` use the engine with legacy fallbacks.
- [ ] Eval suite `ml-model-quality` runs through `Eval_Run_Store` and the regression detector.
- [ ] Learned tool scorer pilot is behind `wp_mcp_ai_harness_tool_score` and a feature flag.
- [ ] `lib/core` passes PHPStan level 8 with no new baseline entries.
- [ ] Folder READMEs, tool reference, and operator guide are updated.
- [ ] Rollback path verified (flag off, previous champion promoted).

---

## 17. Stacked PR plan

| PR | Contents | Review focus |
|---|---|---|
| 1 | Contracts, value objects, math, preprocessing, metrics, fixtures | API shape; numerical correctness |
| 2 | Linear regression, K-means, KNN | Estimator conformance; K-means validation |
| 3 | Naive Bayes, logistic regression | Log-space math; IRLS stability |
| 4 | Decision tree, random forest | Split correctness; serialisation size |
| 5 | SVM | Convergence and row ceilings |
| 6 | Serializer, `MlModelStore` adapter | Security; versioning |
| 7 | Pro service, four tools, registration, toolkit metadata | Envelope; capabilities; sanitisation |
| 8 | CV, evaluation report, explainability | Metric edge cases |
| 9 | Eval suite, artifact promotion, learned scorer pilot | Harness compatibility |
| 10 | Domain migrations, docs, release note | Backward compatibility |

PRs 2–5 can be developed in parallel after PR 1; each stacks on PR 1 only. PR 6 stacks on PR 2 (needs a serialisable estimator). PR 7 stacks on PR 4 and PR 6.

---

## 18. File manifest

### `lib/core` — new files

| File | Purpose |
|---|---|
| `src/Domain/Contract/EstimatorInterface.php` | Shared estimator contract |
| `src/Domain/Contract/ClassifierInterface.php` | `predict_proba` |
| `src/Domain/Contract/RegressorInterface.php` | Numeric predictions |
| `src/Domain/Contract/ClustererInterface.php` | Centroids + inertia |
| `src/Domain/Contract/ModelStoreInterface.php` | Persistence port |
| `src/Domain/Contract/TrainingDataProviderInterface.php` | Row source port |
| `src/Domain/Contract/MetricSinkInterface.php` | Optional metrics port |
| `src/Domain/Ml/ValueObject/TrainingSet.php` | Rows + feature spec |
| `src/Domain/Ml/ValueObject/FeatureSpec.php` | Feature names/types |
| `src/Domain/Ml/ValueObject/Prediction.php` | Prediction record |
| `src/Domain/Ml/ValueObject/ModelArtifact.php` | Versioned model record |
| `src/Domain/Ml/ValueObject/EvaluationReport.php` | Metrics + split + warnings |
| `src/Domain/Ml/Service/Preprocessor.php` | Transform chain |
| `src/Domain/Ml/Service/StandardScaler.php` | Z-score scaling |
| `src/Domain/Ml/Service/MinMaxScaler.php` | Range scaling |
| `src/Domain/Ml/Service/OneHotEncoder.php` | Categorical encoding |
| `src/Domain/Ml/Service/SimpleImputer.php` | Missing values |
| `src/Domain/Ml/Service/Pipeline.php` | Compose transforms + estimator |
| `src/Domain/Ml/Service/TrainTestSplitter.php` | Random/stratified/temporal |
| `src/Domain/Ml/Service/CrossValidator.php` | k-fold variants |
| `src/Domain/Ml/Service/RegressionMetrics.php` | MAE/MSE/RMSE/R²/MAPE |
| `src/Domain/Ml/Service/ClassificationMetrics.php` | Accuracy/P/R/F1/AUC/confusion |
| `src/Domain/Ml/Service/ClusteringMetrics.php` | Inertia/silhouette |
| `src/Domain/Ml/Exception/EstimatorNotFittedException.php` | Unfitted use |
| `src/Domain/Ml/Exception/SingularMatrixException.php` | Solve failure |
| `src/Domain/Ml/Exception/InvalidTrainingDataException.php` | Bad input |
| `src/Domain/Ml/Exception/ModelSchemaException.php` | Bad artifact |
| `src/Infrastructure/Ml/Math/Matrix.php` | Linear algebra |
| `src/Infrastructure/Ml/Math/Distance.php` | Distance metrics |
| `src/Infrastructure/Ml/Math/Stats.php` | Stable numerics |
| `src/Infrastructure/Ml/Math/SeededRandom.php` | Deterministic RNG |
| `src/Infrastructure/Ml/Algorithm/LinearRegression.php` | OLS/ridge |
| `src/Infrastructure/Ml/Algorithm/LogisticRegression.php` | IRLS/GD |
| `src/Infrastructure/Ml/Algorithm/DecisionTree.php` | CART |
| `src/Infrastructure/Ml/Algorithm/RandomForest.php` | Bagged trees |
| `src/Infrastructure/Ml/Algorithm/KNearestNeighbors.php` | KNN |
| `src/Infrastructure/Ml/Algorithm/SupportVectorMachine.php` | Linear/RBF SVM |
| `src/Infrastructure/Ml/Algorithm/KMeans.php` | k-means++ |
| `src/Infrastructure/Ml/Algorithm/NaiveBayes.php` | Gaussian/multinomial |
| `src/Infrastructure/Ml/Serializer/JsonModelSerializer.php` | Safe JSON |

### `lib/core` — tests and docs

| File | Purpose |
|---|---|
| `tests/Unit/Infrastructure/Ml/Math/MatrixTest.php` | Algebra + singular case |
| `tests/Unit/Infrastructure/Ml/Math/StatsTest.php` | Stable numerics |
| `tests/Unit/Infrastructure/Ml/Algorithm/*Test.php` | One per estimator |
| `tests/Unit/Domain/Ml/Service/*Test.php` | Preprocessing, splits, metrics, CV |
| `tests/Fixtures/ml/*.json` | Golden fixtures |
| `tests/Support/Fixtures.php` | Fixture loader with tolerance |
| `src/Application/Ml/README.md` | Folder map |
| `src/Domain/Ml/README.md` | Folder map |
| `src/Infrastructure/Ml/README.md` | Folder map |

### `lib/wordpress-adapter` — new files

| File | Purpose |
|---|---|
| `src/Adapter/MlModelStore.php` | CPT-backed `ModelStoreInterface` |
| `src/Adapter/MlTrainingData.php` | Read-only row source |
| `README.md` | Add adapter rows to the public-surface table |

### Pro addon — new files

| File | Purpose |
|---|---|
| `includes/ml/class-wp-mcp-ai-ml-service.php` | Train/predict/evaluate orchestration |
| `includes/ml/class-wp-mcp-ai-ml-training-data-provider.php` | Provider composition |
| `includes/ml/providers/class-wp-mcp-ai-ml-woocommerce-provider.php` | Order features |
| `includes/ml/providers/class-wp-mcp-ai-ml-crm-provider.php` | CRM features |
| `includes/ml/providers/class-wp-mcp-ai-ml-metrics-provider.php` | Eval/acceptance features |
| `includes/ml/class-wp-mcp-ai-ml-eval-suite.php` | `ml-model-quality` suite |
| `includes/ml/class-wp-mcp-ai-ml-drift-monitor.php` | Prediction/performance monitoring |
| `includes/tools/analytics/class-wp-mcp-ai-tool-ml-train.php` | `ml_train` |
| `includes/tools/analytics/class-wp-mcp-ai-tool-ml-predict.php` | `ml_predict` |
| `includes/tools/analytics/class-wp-mcp-ai-tool-ml-evaluate.php` | `ml_evaluate` |
| `includes/tools/analytics/class-wp-mcp-ai-tool-ml-list-models.php` | `ml_list_models` |
| `includes/ml/README.md` | Folder map |

### Existing files — modified

| File | Change |
|---|---|
| `addons/pro/mcp-ai-wpoos-pro.php` | Register four tools in `wp_mcp_ai_pro_register_tools()` |
| `includes/toolkit-metadata-mapping.php` | Add four slugs under DATA & ANALYTICS |
| `lib/core/src/Domain/README.md` | Add `Ml/` — update counts |
| `lib/core/src/Application/README.md` | Add `Ml/` — update counts |
| `lib/wordpress-adapter/README.md` | Add adapter rows |
| `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-customer-segmentation-ml.php` | Use `KMeans`; additive fields |
| `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-revenue-forecast.php` | Use `LinearRegression`; fix interval; add metrics |
| `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-churn-prediction.php` | Use `LogisticRegression`; keep scorecard fallback |
| `addons/pro/includes/tools/ecommerce/class-wp-mcp-ai-tool-inventory-forecast.php` | Optional model-based block |
| `docs/tool-reference.md` | Document four tools |

---

## 19. Implementation standards consulted

These supplement the gap-analysis research file with plan-specific sources.

| Source | Type | Used for |
|---|---|---|
| PHPUnit, *Assertions* — https://docs.phpunit.de/en/12.5/assertions.html | Vendor documentation | `assertEqualsWithDelta()` and the delta requirement for floats |
| OWASP, *Deserialization Cheat Sheet* — https://cheatsheetseries.owasp.org/cheatsheets/Deserialization_Cheat_Sheet.html | Normative guidance | JSON-only model serialization; never `unserialize()` |
| OWASP WSTG, *Insecure Deserialization* — https://wstg.owasp.org/latest/4-Web_Application_Security_Testing/07-Injection/23-Insecure_Deserialization/ | Normative guidance | Allow-list algorithms; integrity checks |
| IRLS/Newton-Raphson references (e.g. https://www.numberanalytics.com/blog/quick-convergence-newton-irls-logit-fit) | Practitioner | IRLS default for small/medium logistic fits; Cholesky/linear solve; stability caveats |
| scikit-learn estimator and metric docs (see research file) | De facto | Contract and metric definitions |
| MLflow registry docs (see research file) | De facto | Version/alias promotion semantics |
| `lib/core` conventions | Repo | PSR-4, `declare(strict_types=1)`, PHPStan 8, test layout |
| `lib/wordpress-adapter` README | Repo | Adapter file conventions |
| `WP_MCP_AI_Tool_Churn_Prediction` | Repo | Tool method shape and availability gating |

---

## 20. Open questions

1. **Model store ceiling.** CPT content is practical for small models; random forests with 100 trees may approach the 256 KB ceiling. Confirm the cap and decide whether to store tree arrays more compactly or move payloads to a custom table.
2. **Training-data adapter granularity.** One generic provider with a query spec, or one adapter per source? This plan assumes per-source Pro providers over one generic adapter port.
3. **Explainability scope.** Permutation importance for every model is expensive; decide whether it is default or opt-in.
4. **Calibration.** Platt scaling requires a separate calibration set; decide whether to reserve one in the split policy or reuse cross-validated predictions.
5. **PHP 8.1.** Confirm that gating ML to 8.2+ is acceptable for the supported install base.
6. **Learned scorer rollout.** Decide whether the pilot is a separate proposal (recommended) or part of this plan's final phase.

---

## 21. Implementation status at first merge (superseded by §33)

> This section records the state at the first merge. **§33 is the current status**, including the RabbitMQ contract hardening and the Part II gaps.

| Epic | Status | Notes |
|---|---|---|
| 0 — Foundation | **Complete** | Contracts, value objects, math, preprocessing, splits, metrics, CV |
| 1 — Estimators | **Complete** | All eight algorithms with unit tests and import/export |
| 2 — Serialization + store | **Complete** | JSON serializer + CPT-backed `MlModelStore` with aliases |
| 3 — Pro service + tools | **Complete** | `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models`, `data_analytics` tagging |
| 4 — Evaluation + explainability | **Partial** | Metrics and CV implemented; explainability is not yet surfaced in the tools; calibration deferred |
| 5 — Harness integration | **Partial** | `ml-model-quality` suite, run store, regression detector, and the opt-in tool-scorer filter are implemented; automatic outcome training and artifact promotion are not yet wired |
| 6 — Domain migrations | **Partial** | Segmentation and revenue forecasting use the engine; churn uses a stored `churn-model` when present and a calibrated scorecard otherwise; inventory forecasting is unchanged |
| 7 — Docs + release | **Partial** | Folder READMEs and this plan are current; `docs/tool-reference.md` is not yet updated |

### Validation snapshot

- `lib/core`: 4,878 tests / 25,446 assertions, PHPStan level 8 clean.
- New ML tests: 40 tests / 103 assertions.
- Pro ML files: WPCS clean; adapter PSR-12 clean.
- Harness smoke: cold-start and regression paths verified against the real run store and detector.
- Migration smoke: engine-backed forecast metrics, segmentation diagnostics, and scorecard monotonicity verified.
- Pro PHPUnit file `addons/pro/tests/test-ml-harness.php` is added; local execution was blocked by an incomplete root `vendor/` PHPUnit install, so it is expected to run in CI.

---

# Part II — Runtime, Service, and Governance Enhancements

Part I specified the engine and the WordPress tool surface. Part II closes the gaps exposed by the first implementation: there is no shared runtime service, no Laravel profile, no async surface, no cache, no model-card/drift lifecycle, and the RabbitMQ path published a message shape the only consumer discarded. It also records the standards those additions must satisfy.

The sections below are normative for the next implementation loop. Existing decisions D1–D9 remain in force unless explicitly superseded.

---

## 22. Runtime profiles — WordPress vs Laravel

### 22.1 Decision D10 — one engine, two operational profiles

The algorithms, preprocessing, metrics, serialization, and `MlService` live in `lib/core` and are shared. Persistence, queueing, scheduling, caching, authorisation, and observability are **runtime profiles** implemented by each adapter.

This is not a fork. A fork would duplicate the numerically sensitive code and make evaluation results incomparable between runtimes. A profile is a thin set of adapters behind the same ports.

```mermaid
flowchart TB
    subgraph Core["lib/core (MIT, PHP 8.2+, zero deps)"]
        S[MlService]
        E[Estimators]
        P[Preprocessing · Metrics · CV]
        R[Serializer · ModelCard · Drift]
        S --> E
        S --> P
        S --> R
    end

    subgraph WP["lib/wordpress-adapter + Pro addon"]
        WS[CPT ModelStore]
        WQ[Action Scheduler / DB queue / RabbitMQ]
        WC[Object cache]
        WT[Tools + capabilities]
    end

    subgraph LV["lib/laravel-adapter"]
        LS[Eloquent ModelStore]
        LQ[Laravel Queue / Horizon]
        LC[Laravel Cache]
        LJ[Jobs + Schedule + Policies]
    end

    S --> WS
    S --> WQ
    S --> WC
    S --> LS
    S --> LQ
    S --> LC
    WT --> S
    LJ --> S
```

### 22.2 Concern-by-concern mapping

| Concern | Shared contract | WordPress profile | Laravel profile |
|---|---|---|---|
| Model persistence | `ModelStoreInterface` | `MlModelStore` (private CPT + payload table) | `LaravelModelStore` (Eloquent `ml_models`) |
| Training rows | `TrainingDataProviderInterface` | Pro providers over `$wpdb`/WooCommerce/CRM | Eloquent providers, tenant-scoped |
| Async execution | `QueueClientInterface` | Action Scheduler → DB queue → RabbitMQ | Native queue (database/Redis/SQS) + Horizon |
| Scheduling | `QueueClientInterface::schedule` | Action Scheduler recurring action | `Schedule::job()` / `Schedule::command()` |
| Cache | `CacheStoreInterface` | `wp_cache_*` group `wp_mcp_ai_ml` | `Cache::remember` / tags |
| Large payloads | `ModelPayloadStoreInterface` (new) | Custom table / uploads | DB LONGTEXT or `Storage::disk()` |
| Authorisation | none (caller-supplied) | `manage_options`, nonces, capability flags | Policies/Gates, tenant scope |
| Observability | `MetricSinkInterface` | `WP_MCP_AI_Logger`, metric event store, eval runs | Laravel logs/events, `JobStatusStore`, Horizon |
| Failure policy | typed exceptions | `WP_Error` envelope, legacy fallback | Job failure → `failed_jobs`, alert |
| Multisite/tenancy | `store_id` in artifact | per-site CPT rows | `tenant_id` column + global scope |

### 22.3 WordPress profile

**Persistence.** Keep the CPT for models at or below 256 KB. Above that, write the payload to `wp_mcp_ai_ml_payloads` (`model_id`, `version`, `payload` LONGBLOB, `content_hash`, `created_at`) and keep only metadata in the CPT. This removes the current undocumented ceiling on random forests. Do not serve payloads from `uploads/` by default: a private table has no public URL and no web-server MIME surprises.

**Queueing.** `QueueClientInterface` already resolves to Action Scheduler, then WP-Cron. RabbitMQ is an optional distribution layer for *tool* jobs only. ML jobs use the dedicated `wp_mcp_ai.ml` exchange so a site can run a separate consumer with a larger memory limit. The adapter must never publish a class-name handler to the tool exchange; the worker cannot resolve it and correctly dead-letters it.

**Scheduling.** Use Action Scheduler for retraining and drift checks. A WP-Cron fallback is acceptable for low-traffic sites but must be documented as best-effort. Every scheduled action must be idempotent and guarded by an atomic lock, because WP-Cron can fire twice.

**Cache.** Use the object cache when present, transients otherwise. Cache the champion alias and the artifact separately. Invalidate on `save()`, `promote()`, and `delete()`. A stale champion is worse than a cache miss.

**Authorisation.** Training and promotion require `manage_options`. Prediction also requires `manage_options` in v1 because scores can expose per-customer behaviour. Model listing may be relaxed to `edit_posts` only after a capability review.

**Failure policy.** Every ML tool reports unavailability with a stable reason (`php_version`, `ml_disabled`, `no_model`, `model_store_unavailable`). Domain tools keep their heuristic path when the engine is unavailable.

### 22.4 Laravel profile

Laravel is the stronger operational framework for this workload, and the plan should use that strength rather than emulate WordPress.

**Persistence.** `LaravelModelStore` with three tables:

```
ml_models(
  id, tenant_id nullable, name, algorithm, version,
  params json, feature_spec json, metrics json, model_card json,
  payload longtext nullable, payload_path nullable,
  content_hash, training_data_hash, code_version, seed,
  status, created_by, created_at, updated_at,
  unique(name, version), index(algorithm), index(status)
)
ml_model_aliases(id, model_id, alias, unique(tenant_id, alias))
ml_model_events(id, model_id, event, actor, metadata json, created_at)
```

**Queueing.** Dedicated jobs, not one generic tool job, for ML:

| Job | Queue | Tries | Backoff | Timeout | Uniqueness |
|---|---|---|---|---|---|
| `TrainModelJob` | `ml` | 3 | `[30,120,300]` | 900 s | `ShouldBeUnique` by model name + `WithoutOverlapping` |
| `EvaluateModelJob` | `ml` | 3 | `[30,120,300]` | 600 s | `WithoutOverlapping` per model |
| `BatchPredictJob` | `ml` | 3 | `[15,60,120]` | 600 s | none; `Bus::batch()` for chunks |
| `RetrainModelJob` | `ml` | 1 | — | 900 s | `ShouldBeUnique` |

Set `retry_after` on the connection above the longest job timeout. Laravel's documentation is explicit: the job timeout must be shorter than `retry_after`, or a job can run twice. Enable `after_commit` on the connection (or dispatch `->afterCommit()`) so a training job cannot read a model row that has not committed.

**Scheduling.** In `routes/console.php`:

```php
Schedule::job(new RetrainModelJob('churn-model'))->dailyAt('02:00')->withoutOverlapping()->onOneServer();
Schedule::job(new EvaluateModelJob('churn-model'))->weekly()->withoutOverlapping();
Schedule::command('queue:prune-batches')->daily();
```

`onOneServer()` requires a shared cache. Document that requirement.

**Cache.** `Cache::remember("ml:model:{$id}:{$version}", 3600, ...)`; `Cache::lock("ml:train:{$name}", 900)` around training. Prefer Redis tags where available; fall back to explicit keys because the database/file drivers do not support tags.

**Authorisation.** A `MlModelPolicy` (`viewAny`, `train`, `promote`, `delete`) plus tenant scoping. Console commands run with an explicit actor (`--actor=`) so the audit trail is not anonymous.

**Storage.** Use `Storage::disk(config('nvoos.ml.disk'))` for payloads above the DB threshold. Store a relative path plus the content hash; never trust a path from a job payload.

### 22.5 Why Laravel is not a separate implementation

The temptation is to rewrite the estimators in Laravel-native style. Reject it:

- Two implementations double the numerical test surface and drift silently.
- Evaluation reports would stop being comparable across runtimes.
- The serializer/allow-list security boundary would need duplicating.
- The WordPress runtime is the compatibility constraint; the Laravel runtime is the operational reference. Keeping one engine lets Laravel prove the design while WordPress keeps its shims.

The Laravel profile may add **operational** code (jobs, policies, migrations, commands). It must not add estimator code.

### 22.6 Parity matrix (definition of done)

| Capability | WordPress | Laravel |
|---|---|---|
| Train / predict / evaluate / list | ✅ tools | ☐ console + service |
| Async train/evaluate | ☐ `ml_job_status` | ☐ jobs |
| Model versions + aliases | ✅ CPT | ☐ tables |
| Champion cache invalidation | ☐ | ☐ |
| Scheduled retraining | ☐ | ☐ |
| Drift report | ☐ | ☐ |
| Model card | ☐ | ☐ |
| Tenant/site isolation | per site | `tenant_id` |
| Held-out eval gate | ✅ suite | ☐ |

---

## 23. Service topology and load strategy

### 23.1 Load tiers

| Tier | Where | Workload | Budget | Trigger |
|---|---|---|---|---|
| **T0 inline** | Web request | Predict ≤ 1,000 rows, cached model, linear/logistic/KNN with small `n` | 150 ms p95 | `ml_predict` default |
| **T1 queue** | Same PHP host | Train ≤ 50k rows × 50 features; evaluate; batch predict ≤ 10k | 300–900 s, 512 MB | `async=true` or rows above T0 cap |
| **T2 dedicated worker** | Long-lived PHP process | Train, retrain, large batch | 900 s, 512 MB–1 GB | RabbitMQ `ml.*` queue or Laravel `ml` queue |
| **T3 external inference** | Optional sidecar | Only if T2 consistently exceeds budget | HTTP, 30 s | Not in v1 |

**Rule:** T0 never trains. Training in a web request is the single easiest way to hit `max_execution_time` and leave a half-written model. `ml_train` must default to async when the row count or estimator budget exceeds the inline cap.

### 23.2 Service capability matrix

| Service | What it actually is in this repo | Use for ML | Do not use for |
|---|---|---|---|
| **RabbitMQ** | Real AMQP client (`includes/class-wp-mcp-ai-rabbitmq-client.php`) with exchanges, DLQ, priorities; `bin/queue-worker.php` consumer | T2 ML jobs, priority routing, DLQ for failed training | Blocking web requests; the only queue (needs a worker) |
| **Redis / Memcached** | `CacheStore` adapters in both runtimes | Artifact cache, champion pointer, locks, rate limits | Source of truth; durable job status |
| **Action Scheduler / DB queue** | WP `QueueClient` default | T1 jobs, retries, scheduling | Long CPU-bound training without a worker timeout |
| **Laravel queue + Horizon** | Native queue; `NvoosToolJob`; `JobStatusStore` | T1/T2, batches, retries, unique/overlap, metrics | Nothing relevant; this is the reference profile |
| **Velocity** | Cloudways managed Node/static (Astro) | Read-only model dashboard, model-card viewer, optional inference sidecar | PHP training; PHP code execution |
| **media-worker** | External HTTP sidecar (`WP_MEDIA_WORKER_URL`) | Heavy media, not tabular ML | Tabular training/prediction in v1 |
| **Hermes agent** | **Not in this repo** (only Hermes LLM model IDs) | Nothing in-process; an external agent can call `ml_predict` over MCP | Assuming an integration that does not exist |
| **MySQL** | CPT, job store, eval runs | Metadata, small payloads, job status | Multi-MB model blobs without a size policy |
| **WP-Cron / Cloudways cron** | 1-minute worker invocation | Batch drain, heartbeat refresh | Guaranteed exactly-once execution |

**Hermes clarification.** The repository contains `Hermes-2-Pro-Llama-3-8B` and `Hermes-3-Llama-3.1-8B` as LLM model IDs, not an agent service. If the intended Hermes is an external agent runtime, it is an MCP client: it calls `ml_train` / `ml_predict` like any other caller, and no adapter is required. This is recorded as an open question, not an integration.

### 23.3 RabbitMQ contract v1 — implemented

The previous mismatch is fixed. The published message now carries both key pairs so old and new consumers agree:

```json
{
  "schema_version": 1,
  "kind": "tool",
  "job_id": "5f0c…",
  "tool_name": "ml_train",
  "handler": "ml_train",
  "arguments": { "algorithm": "logistic_regression", "async": false },
  "payload":  { "algorithm": "logistic_regression", "async": false },
  "context": { "user_id": 7, "source": "wp_mcp_ai_queue_client" },
  "priority": "normal",
  "created_at": "2026-12-02 10:00:00",
  "user_id": 7,
  "assistant_id": 0
}
```

Routing:

| Priority | Exchange | Routing key | Queue |
|---|---|---|---|
| high | `wp_mcp_ai.tools` | `execute.high` | `tool.execution.priority.high` |
| normal | `wp_mcp_ai.tools` | `execute.normal` | `tool.execution` |
| async | `wp_mcp_ai.tools` | `execute.async` | `tool.execution.async` |
| train | `wp_mcp_ai.ml` | `ml.train` | `ml.train` |
| evaluate | `wp_mcp_ai.ml` | `ml.evaluate` | `ml.evaluate` |
| predict | `wp_mcp_ai.ml` | `ml.predict` | `ml.predict` |
| retrain | `wp_mcp_ai.ml` | `ml.retrain` | `ml.retrain` |

Consumer rules now enforced by `bin/queue-worker.php`:

1. Accept canonical (`tool_name` + `arguments`) and legacy (`handler` + `payload`) shapes.
2. Reject class-name handlers to the DLQ instead of silently acking.
3. Check `WP_MCP_AI_Job_Store` for `completed` / `cancelled` before executing; skip duplicates.
4. Mark `running`, then `complete()` with the result or error.
5. `nack` without requeue on failure so the DLX captures it.
6. Refresh `wp_mcp_ai_queue_worker_heartbeat` every loop; the adapter suppresses the Action Scheduler fallback only while the heartbeat is fresh.

**Deployment recipes:**

```bash
# Batch drain every minute (Cloudways cron)
php bin/queue-worker.php --rabbitmq --timeout=55

# Dedicated ML consumer (systemd / Autonomous)
php bin/queue-worker.php --rabbitmq --queue=ml.train,ml.evaluate --daemon --memory-limit=512M --max-jobs=100
```

**Why `--max-jobs` matters.** PHP long-running processes leak memory through static caches and the tool registry. Recycling after N jobs is cheaper than debugging an OOM at 2 a.m.

### 23.4 What each service is *not* for

- **RabbitMQ is not a scheduler.** It has no cron. Use Action Scheduler or Laravel Schedule, then enqueue.
- **Redis is not a job store.** Cache expiry can lose status. `Job_Store` / `nvoos_jobs` remain canonical.
- **Velocity is not a PHP host.** It cannot run `lib/core`. A Node sidecar would need a second implementation, which contradicts D10.
- **media-worker is not a general compute sidecar.** It has media endpoints and a media-shaped auth model.
- **Hermes is not a local service.** Do not add a dependency on a name that is not in the dependency graph.

### 23.5 Capacity model and hard caps

| Resource | Default cap | Rationale |
|---|---|---|
| Training rows | 50,000 | 50k × 100 × 8 bytes × 3 copies ≈ 120 MB |
| Features | 100 | Beyond this, require explicit feature selection |
| Inline predict rows | 1,000 | Keeps p95 under 150 ms for linear models |
| Batch predict rows | 10,000 per call, 1,000 per chunk | Bounded memory and progress reporting |
| KNN stored rows | 10,000 | O(n·d) per query |
| SVM RBF rows | 2,000 | Kernel matrix 2,000² × 8 ≈ 32 MB |
| Random forest trees | 50 default, 100 hard cap | Payload size and fit time |
| Tree depth | 8 default, 12 hard cap | Payload size |
| Training seconds | 300 inline / 900 queued | Worker timeout |
| Model payload | 256 KB CPT / 8 MB table / reject above | Storage and load time |

These caps are **enforced in `MlService`**, not in the tools, so every caller gets the same refusal. Each refusal is a typed `ResourceLimitException` with a stable code and the cap name.

---

## 24. `lib/core` enhancements

### 24.1 `Application/Ml/MlService` — the missing shared orchestrator

The current `WP_MCP_AI_ML_Service` (486 lines) mixes orchestration with WordPress concerns. Extract the orchestration into `lib/core/src/Application/Ml/MlService.php` and leave the Pro class as a thin mapper.

```php
namespace Nvoos\Core\Application\Ml;

final class MlService
{
    public function __construct(
        private readonly ModelStoreInterface $store,
        private readonly TrainingDataProviderInterface $data,
        private readonly EstimatorFactory $factory,
        private readonly ?MetricSinkInterface $metrics = null,
        private readonly ?CacheStoreInterface $cache = null,
        private readonly ?QueueClientInterface $queue = null,
    ) {}

    public function train(TrainingRequest $request): TrainingResult;
    public function predict(PredictionRequest $request): PredictionResult;
    public function evaluate(EvaluationRequest $request): EvaluationReport;
    /** @return list<ModelArtifact> */
    public function listModels(string $algorithm = '', int $limit = 50): array;
    public function promote(string $id, string $alias): ModelArtifact;
    public function enqueueTraining(TrainingRequest $request): string;
    public function jobStatus(string $jobId): JobStatus;
}
```

Rules:

- `MlService` depends only on core contracts. No `WP_*`, no `Illuminate\*`, no `$wpdb`.
- All caps, split policy, calibration, leakage checks, and model-card generation live here.
- Every exception is typed. The adapter maps exceptions to `WP_Error` or a Laravel exception; `MlService` never returns a framework error type.
- `train()` is synchronous. `enqueueTraining()` is the async entry point and returns a job id.
- Caching is optional: if `CacheStoreInterface` is null, the service still works.

**Migration path.** `WP_MCP_AI_ML_Service` becomes:

```php
final class WP_MCP_AI_ML_Service {
    public function __construct(private readonly MlService $service) {}
    public function train(array $args, array $context): array|WP_Error { /* validate + map */ }
}
```

No behaviour change in the tools; the Pro class loses ~300 lines of orchestration.

### 24.2 Request and result value objects

```
lib/core/src/Domain/Ml/ValueObject/TrainingRequest.php
lib/core/src/Domain/Ml/ValueObject/PredictionRequest.php
lib/core/src/Domain/Ml/ValueObject/EvaluationRequest.php
lib/core/src/Domain/Ml/ValueObject/TrainingResult.php
lib/core/src/Domain/Ml/ValueObject/PredictionResult.php
lib/core/src/Domain/Ml/ValueObject/MlBudget.php
```

`TrainingRequest` fields: `name`, `algorithm`, `params`, `feature_spec`, `target`, `source`, `split_policy` (`random|stratified|temporal|group`), `time_key`, `entity_key`, `test_size`, `gap`, `seed`, `calibration`, `async`, `idempotency_key`, `budget`.

Validation rules:

- `algorithm` is allow-listed.
- `target` is present for supervised algorithms and absent for clustering.
- `time_key` is required when `split_policy=temporal`.
- `entity_key` is required when `split_policy=group`.
- `seed` is required when the estimator is randomised, or generated and recorded.
- `budget` is clamped to the global caps; a caller may lower a cap, never raise it.

### 24.3 `FeatureSpec` v2

The current spec stores names/types. Add:

| Field | Type | Purpose |
|---|---|---|
| `time_key` | `?string` | Temporal split and leakage checks |
| `entity_key` | `?string` | Group split (customer/order/site) |
| `target_key` | `?string` | Prevents target-as-feature |
| `protected` | `list<string>` | PII fields excluded from explanations |
| `categories` | `array<string,list<string>>` | Frozen one-hot vocabulary |
| `nullable` | `list<string>` | Imputation contract |
| `version` | `int` | Spec compatibility |

`predict()` must reject a row whose keys do not match the fitted spec exactly. Extra keys are an error, not silently ignored: a renamed feature is a silent accuracy regression.

### 24.4 `ModelArtifact` v2 and `ModelCard`

Add to `ModelArtifact`:

| Field | Type | Purpose |
|---|---|---|
| `content_hash` | `string` | SHA-256 of the canonical payload; integrity check on load |
| `training_data_hash` | `string` | Reproducibility and lineage |
| `code_version` | `string` | Engine version that produced the artifact |
| `parent_version` | `?int` | Retraining lineage |
| `model_card` | `ModelCard` | Governance record |
| `size_bytes` | `int` | Enforced before write |
| `created_by` | `int|string` | Audit actor |

`ModelCard` fields: `intended_use`, `out_of_scope`, `factors`, `training_window`, `row_count`, `feature_count`, `label_definition`, `metrics`, `baseline`, `calibration`, `evaluation_data`, `caveats`, `pii_flags`, `ethical_considerations`, `owner`, `approver`, `created_at`.

`ModelCard` is generated, not hand-written. It is stored with the artifact and returned by `ml_list_models` (redacting payloads).

### 24.5 Calibration

New files:

```
lib/core/src/Domain/Ml/Service/Calibration/PlattCalibrator.php
lib/core/src/Domain/Ml/Service/Calibration/IsotonicCalibrator.php
lib/core/src/Domain/Ml/Service/Calibration/CalibrationReport.php
```

Rules:

- Fit the calibrator on held-out predictions only. Never on the training rows.
- `sigmoid` (Platt) is the default for SVM and small samples.
- `isotonic` is allowed above ~1,000 calibration samples; below that, prefer sigmoid because isotonic overfits.
- Logistic regression defaults to `none`: its logit link is already calibrated when unpenalised.
- Report Brier score, log loss, expected calibration error (10 bins), and the reliability bins.
- Calibration must not change ranking metrics when using a strictly monotonic sigmoid; isotonic can introduce ties and change AUC. Record the method in the evaluation report.

### 24.6 Explainability

New files:

```
lib/core/src/Domain/Ml/Service/Explain/PermutationImportance.php
lib/core/src/Domain/Ml/Service/Explain/CoefficientReport.php
lib/core/src/Domain/Ml/Service/Explain/TreePathReport.php
lib/core/src/Domain/Ml/Service/Explain/NeighborReport.php
lib/core/src/Domain/Ml/Service/Explain/CentroidReport.php
```

Policy:

- Native importance first (coefficients, tree impurity, centroid distances).
- Permutation importance is the fallback; cap permutations at 10 and rows at 1,000.
- Explanations are opt-in (`explain=true`) and never run on every predict.
- Protected/PII features are excluded from explanation output even if they are model inputs.
- Explanation output is aggregate or per-row but never includes raw training rows.

### 24.7 Drift

New files:

```
lib/core/src/Domain/Ml/Service/Drift/PopulationStabilityIndex.php
lib/core/src/Domain/Ml/Service/Drift/NumericDrift.php
lib/core/src/Domain/Ml/Service/Drift/CategoricalDrift.php
lib/core/src/Domain/Ml/ValueObject/DriftReport.php
```

Rules:

- Compare a reference window (training distribution) with a current window.
- PSI for numeric features (10 bins, epsilon guard); chi-square for categorical.
- Report per-feature drift, missing-rate drift, prediction-distribution drift, and realised-performance drift.
- Thresholds are advisory (PSI > 0.2 = material); the alert goes through the existing regression detector, not a new transport.
- Drift needs labelled outcomes for realised performance; until labels arrive, report data drift only.

### 24.8 Split policy enforcement

This closes the known bug: `ml_train` currently uses a random split even for temporal data.

Policy order (first match wins):

1. `split_policy=temporal` → `time_key` required; no shuffle; `gap` applied.
2. `split_policy=group` → `entity_key` required; group-aware split.
3. Classification with minority class < 20% → stratified.
4. Otherwise random, seeded.

If a caller requests `random` while `time_key` is present, the service **overrides to temporal** and adds a warning, unless `allow_random_split=true` is explicitly set. The explicit opt-out is recorded in the evaluation report and model card. This is the only safe default for time-ordered business data.

Add `TimeSeriesCrossValidator` (expanding window, `gap`) mirroring scikit-learn's `TimeSeriesSplit`, and `GroupKFold` with optional stratification.

### 24.9 Resource guard and batch predictor

```
lib/core/src/Domain/Ml/Service/ResourceGuard.php
lib/core/src/Domain/Ml/Service/BatchPredictor.php
lib/core/src/Domain/Ml/Exception/ResourceLimitException.php
```

`ResourceGuard::assertTraining()` checks rows, features, trees, depth, seconds, and payload bytes before `fit()`. `ResourceLimitException` carries `limit_name`, `limit_value`, `actual_value`, and a remediation hint.

`BatchPredictor` chunks rows (default 1,000), calls `predict()` per chunk, aggregates, and invokes an optional progress callback `(int $done, int $total): void`. It stops on the first error and returns the successful prefix plus the error, so a partial batch is never reported as complete.

### 24.10 Integrity

- `content_hash` is computed over a canonical JSON encoding (sorted keys, fixed precision).
- `ModelStoreInterface::load()` verifies the hash before deserialization.
- Optional HMAC: the adapter supplies a secret; `JsonModelSerializer` verifies `hmac` when present. A missing HMAC is allowed for legacy artifacts; a wrong HMAC is a hard failure.
- Never `unserialize()`. JSON only.
- Reject payloads with unknown top-level keys, unknown algorithms, or an unknown schema version.

---

## 25. Adapter enhancements

### 25.1 WordPress adapters

New/changed files:

| File | Change |
|---|---|
| `lib/wordpress-adapter/src/Adapter/MlModelStore.php` | Add hash verification, payload-table spill, cache invalidation, audit hook |
| `lib/wordpress-adapter/src/Adapter/MlPayloadStore.php` | New: `wp_mcp_ai_ml_payloads` table, LONGBLOB, keyed by model/version |
| `lib/wordpress-adapter/src/Adapter/MlArtifactCache.php` | New: object-cache wrapper with version keys |
| `lib/wordpress-adapter/src/Adapter/MlTrainingData.php` | New: paginated, keyset, read-only row source |
| `lib/wordpress-adapter/src/Adapter/MlMetricSink.php` | New: writes to `WP_MCP_AI_Metric_Event_Store` |
| `addons/pro/includes/ml/class-wp-mcp-ai-ml-service.php` | Thin wrapper over `MlService` |
| `addons/pro/includes/ml/class-wp-mcp-ai-ml-job-dispatcher.php` | New: async routing + idempotency |
| `addons/pro/includes/ml/providers/*.php` | WooCommerce, CRM, metrics, inventory providers |

Rules:

- The payload table is created on activation with `dbDelta`, versioned by an option, and removed only on uninstall when the "delete data" setting is enabled.
- The table is never exposed through REST.
- `MlModelStore::delete()` also deletes payload rows and invalidates caches.
- Audit events: `model_saved`, `model_promoted`, `model_deleted`, `model_trained` with actor and model id.
- The cache key includes the blog id on multisite: `ml:{blog_id}:model:{id}:{version}`.

### 25.2 Laravel adapters

New/changed files:

| File | Purpose |
|---|---|
| `lib/laravel-adapter/src/Adapter/LaravelModelStore.php` | `ModelStoreInterface` over Eloquent |
| `lib/laravel-adapter/src/Models/MlModel.php` | Eloquent model + casts |
| `lib/laravel-adapter/src/Models/MlModelAlias.php` | Alias model |
| `lib/laravel-adapter/database/migrations/*_create_ml_tables.php` | Three tables |
| `lib/laravel-adapter/src/Adapter/LaravelTrainingDataProvider.php` | Base provider + registry |
| `lib/laravel-adapter/src/Jobs/TrainModelJob.php` | Train |
| `lib/laravel-adapter/src/Jobs/EvaluateModelJob.php` | Evaluate |
| `lib/laravel-adapter/src/Jobs/BatchPredictJob.php` | Chunked predict |
| `lib/laravel-adapter/src/Jobs/RetrainModelJob.php` | Scheduled retrain |
| `lib/laravel-adapter/src/Policies/MlModelPolicy.php` | Authorisation |
| `lib/laravel-adapter/src/Console/Commands/Ml*.php` | `nvoos:ml:{train,evaluate,promote,list,prune}` |

Bindings in `NvoosServiceProvider`:

```php
$this->app->bind( ModelStoreInterface::class, LaravelModelStore::class );
$this->app->bind( TrainingDataProviderInterface::class, LaravelTrainingDataProvider::class );
$this->app->singleton( MlService::class );
```

Rules:

- Every job sets `tries`, `backoff()`, `timeout`, `failOnTimeout`, and `retryUntil()`.
- `TrainModelJob` implements `ShouldBeUnique` keyed by `tenant:name` and uses `WithoutOverlapping`.
- `BatchPredictJob` uses `Bus::batch()` and records the batch id on the job row.
- `promote()` is transactional: clear the old alias, set the new alias, write an event, invalidate the cache.
- Tests use `Queue::fake()`, `Bus::fake()`, `Storage::fake()`, `RefreshDatabase`, and assert the middleware, not just the dispatch.
- The base `Testbench` case must register the service provider and the migrations.

### 25.3 Decision D11 — model payload ceiling

**Problem.** A 100-tree random forest at depth 10 does not fit the CPT's practical 256 KB ceiling once JSON overhead is included. The current plan says "document the ceiling" but does not decide what happens above it.

**Decision:**

| Size | Storage | Behaviour |
|---|---|---|
| ≤ 256 KB | CPT `post_content` | Default |
| 256 KB – 8 MB | `wp_mcp_ai_ml_payloads` table | Transparent spill; one row per model version |
| > 8 MB | Reject | `ml_model_too_large` with a hint to reduce trees/depth or use a linear model |

The threshold is a filter (`wp_mcp_ai_ml_payload_table_threshold`) so a host can tune it. The serializer reports `size_bytes` before write; the store decides, not the tool.

### 25.4 Cache contract

| Key | Value | TTL | Invalidate on |
|---|---|---|---|
| `ml:{scope}:model:{id}:{version}` | Artifact array | 1 h | save/delete |
| `ml:{scope}:alias:{alias}` | Model id + version | 5 min | promote/delete |
| `ml:{scope}:missing:{id}` | `1` | 60 s | save |
| `ml:{scope}:lock:train:{name}` | Lock token | 15 min | job end |

`scope` is the blog id on WordPress and the tenant id on Laravel (or `global`). Negative caching prevents a deleted-model lookup from hammering the database on every chat turn.

Stampede protection: on a miss, acquire a short lock, re-check, load, set. If the lock is unavailable, return the stale value when one exists; otherwise wait briefly.

### 25.5 Job status contract

Extend `JobStatus` (core entity) with optional fields:

| Field | Type | Purpose |
|---|---|---|
| `stage` | `?string` | `loading`, `splitting`, `fitting`, `evaluating`, `persisting` |
| `progress` | `?int` | 0–100 |
| `eta_seconds` | `?int` | Rough estimate |
| `model_id` | `?string` | Links the job to the artifact |

WordPress stores progress in a transient (`wp_mcp_ai_ml_job_progress_{job_id}`) to avoid a schema change to `wp_mcp_ai_concurrent_jobs`. Laravel adds nullable columns to `nvoos_jobs` via migration. Both are best-effort: the durable status remains `queued|running|completed|failed|cancelled`.

---

## 26. Async ML surface

### 26.1 Tool changes

`ml_train` and `ml_evaluate` gain:

| Argument | Type | Default | Notes |
|---|---|---|---|
| `async` | bool | `false` | Force queue even below the inline cap |
| `priority` | string | `normal` | `high|normal|async`; maps to RabbitMQ routing / Laravel queue |
| `idempotency_key` | string | `null` | Duplicate calls return the same job id |

`ml_predict` gains `async` only for batches above the inline cap. A single-row prediction must stay inline.

Success envelope for async:

```php
array(
    'success' => true,
    'job'     => array(
        'id'          => 'job_…',
        'status'      => 'queued',
        'poll_tool'   => 'ml_job_status',
        'poll_args'   => array( 'job_id' => 'job_…' ),
    ),
)
```

### 26.2 `ml_job_status` tool

New tool: `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-ml-job-status.php`.

| Field | Value |
|---|---|
| Slug | `ml_job_status` |
| Capability | `manage_options` |
| Type | read-only |
| Toolkit | `data_analytics` |

Returns: `job_id`, `status`, `stage`, `progress`, `model_id`, `metrics` (when complete), `error` (when failed), `attempts`, timestamps. Never returns the raw payload or the model artifact.

### 26.3 Idempotency

WordPress: an option `wp_mcp_ai_ml_idempotency_{hash}` holding the job id, TTL 24 h. Laravel: a `ml_job_idempotency` table or a cache key with the same TTL. The key is `hash(tenant|algorithm|name|data_hash|params_hash)`.

If a duplicate arrives while the first job is queued or running, return the existing job id. If the first job completed more than the TTL ago, allow a new job.

### 26.4 Progress and cancellation

- `MlService` accepts an optional `ProgressReporterInterface`; the adapter injects a reporter that writes the transient/column.
- Stages are coarse and fixed; do not emit per-row progress (write amplification).
- Cancellation uses the existing `QueueClientInterface::cancel()`. A cancelled job must not persist a partial model; `MlService` checks a cancellation callback between stages.

### 26.5 Failure semantics

| Failure | Status | Retry? | User-visible code |
|---|---|---|---|
| Invalid arguments | `failed` | No | `ml_invalid_arguments` |
| Insufficient rows | `failed` | No | `ml_insufficient_data` |
| Resource cap exceeded | `failed` | No | `ml_resource_limit` |
| Singular matrix | `failed` | No (unless ridge) | `ml_singular_matrix` |
| Model store unavailable | `failed` | Yes | `ml_model_store_unavailable` |
| Worker timeout | `failed` | Yes (budget) | `ml_timeout` |
| Worker crash / OOM | `failed` | Yes (once) | `ml_worker_crash` |
| Corrupt artifact | `failed` | No | `ml_model_corrupt` |

Retries are bounded and jittered. A job that fails validation must never be retried: it will fail identically and burn queue capacity.

---

## 27. ML engineering standards gap closure

### 27.1 Split and leakage policy

The engine must actively detect the common leakage modes, not merely offer a splitter:

| Check | Trigger | Action |
|---|---|---|
| Target-as-feature | target key present in feature list | hard error |
| Duplicate rows | duplicate hash ratio > 5% | warning `duplicate_rows` |
| Future leakage | feature timestamp > target timestamp | warning `future_leakage` |
| Target leakage | abs(correlation) > 0.98 | warning `possible_target_leakage` |
| ID-like feature | uniqueness > 0.95 and not categorical | warning `id_like_feature` |
| Temporal order | `time_key` present and random split requested | override to temporal |
| Group leakage | `entity_key` present and random split requested | override to group |

Warnings are returned in `EvaluationReport.warnings` and stored on the model card. They do not block training by default; they do block **promotion** when `require_clean_evaluation` is enabled.

### 27.2 Baselines and imbalance

Every evaluation report includes a baseline:

| Task | Baseline |
|---|---|
| Regression | predict the training mean; report R² relative to it |
| Binary classification | majority class; report accuracy, F1, PR-AUC |
| Multiclass | majority class; report macro F1 |
| Clustering | silhouette of the chosen k vs k−1 and k+1 |

Imbalance rules:

- Minority class < 20% → stratified split, `class_weight=balanced` when supported, and PR-AUC as the headline metric.
- Minority class < 5% → warn that accuracy is misleading; require F1/PR-AUC in the model card.
- Never resample before splitting. Resampling is a training-only transform and must be inside the pipeline.

### 27.3 Calibration and thresholds

- Classification tools return `predict_proba`, not just labels.
- The decision threshold is a parameter (`threshold`, default 0.5) and is recorded in the model card.
- Threshold selection on the validation set is allowed; selection on the test set is forbidden.
- Calibration metrics are mandatory when `predict_proba` is exposed.
- A model used for a business decision (churn outreach, credit-like scoring) must be calibrated and its threshold documented.

### 27.4 Uncertainty

- Metrics from a single holdout are reported with bootstrap confidence intervals (200 resamples, seeded).
- Cross-validation reports mean ± standard deviation per metric.
- Linear regression keeps its prediction interval; other regressors report residual standard error.
- Classification reports the confusion matrix with counts, not only rates.
- Small samples (< 200 rows) get a warning and a recommendation to use CV; the service still runs if the minimum is met.

### 27.5 Reproducibility

A model is reproducible when the evaluation report records:

`algorithm`, `params`, `seed`, `feature_spec version`, `split policy`, `test_size`, `gap`, `row_count`, `feature_count`, `training_data_hash`, `code_version`, `created_at`.

Two runs with the same inputs and seed must produce the same `content_hash` (byte-for-byte for JSON, tolerance-free for stored floats because they are serialized deterministically).

### 27.6 Evaluation report v2

```php
array(
    'algorithm'  => 'logistic_regression',
    'split'      => array(
        'policy'    => 'temporal',
        'time_key'  => 'created_at',
        'test_size' => 0.2,
        'gap'       => 7,
        'seed'      => 42,
    ),
    'dataset'    => array(
        'rows' => 4800, 'features' => 18,
        'missing_rate' => 0.03, 'class_balance' => 0.21,
        'training_window' => array( 'from' => '2025-01-01', 'to' => '2026-06-30' ),
    ),
    'metrics'    => array( 'accuracy' => 0.91, 'f1' => 0.86, 'roc_auc' => 0.93, 'pr_auc' => 0.88 ),
    'ci95'       => array( 'f1' => array( 0.83, 0.89 ) ),
    'baseline'   => array( 'accuracy' => 0.62, 'f1' => 0.00 ),
    'calibration'=> array( 'method' => 'sigmoid', 'brier' => 0.08, 'log_loss' => 0.24, 'ece' => 0.03 ),
    'confusion'  => array( 'tp' => 84, 'fp' => 12, 'tn' => 88, 'fn' => 16 ),
    'warnings'   => array( 'class_imbalance' => true ),
)
```

### 27.7 Model cards

Generated from the artifact and evaluation report. Required sections: intended use, out of scope, factors, training data window/size, label definition, metrics + baseline, calibration, caveats, PII flags, owner/approver, version/lineage.

`ml_list_models` returns the card with `payload` and `params` redacted unless `include_details=true` and the caller is an administrator.

### 27.8 Registry lifecycle

| Stage | Alias | Gate |
|---|---|---|
| Candidate | `candidate` | Training completed; schema valid |
| Shadow | `shadow` | Scored on the same holdout as champion |
| Champion | `champion` | Admission + verification + human/automated approval |
| Archived | none | Superseded; retained for rollback |

Rules: versions are immutable; promotion moves an alias atomically; the previous champion remains addressable by id; deletion of the current champion is refused unless `force=true` and an audit event is written.

---

## 28. Security and governance

### 28.1 Threat model mapped to OWASP ML Top 10

The OWASP Machine Learning Security Top 10 is a draft project, so it is used as a checklist of threat *classes*, not as a certification.

| Threat class | In this system | Control |
|---|---|---|
| Input manipulation | Crafted feature rows at predict time | Schema validation, numeric bounds, NaN/INF rejection, rate limits |
| Data poisoning | Compromised or skewed training source | Source allow-list, provenance hash, row caps, anomaly warnings, human promotion gate |
| Model inversion | Reconstructing training rows from outputs | No raw training rows in responses; aggregate explanations; `manage_options` for predict |
| Membership inference | Detecting whether a row was in training | No per-row confidence beyond calibrated probability; rate limits; no training-set echo |
| Model theft | Extracting coefficients/trees | Capability gates; payload never returned by list tools; optional encryption at rest |
| Supply-chain attack | Tampered model artifact | Allow-listed algorithms, JSON-only, schema validation, SHA-256, optional HMAC |
| Transfer-learning attack | Not applicable in v1 (no pretrained models) | N/A; revisit if external embeddings are added |
| Model skewing | Gradual output manipulation | Drift monitoring, eval gate, alias rollback |
| Output integrity | NaN/INF/out-of-range predictions | Typed validation before envelope; bounds check |
| Model overuse | Using a model outside its intended scope | Model card `out_of_scope`; docs; deprecation warnings |

### 28.2 Controls

- **Capabilities:** `manage_options` for train/predict/evaluate/promote; no `nopriv` route.
- **Nonces:** any admin-ajax/REST surface uses the standard nonce; tools rely on the MCP auth layer.
- **Sanitisation:** two-gate rule at tool entry/exit; feature names are sanitised but values are validated numerically, not just sanitised.
- **Size limits:** request body, row count, feature count, payload bytes, JSON depth.
- **Rate limits:** per user and per model for predict; training is limited by queue concurrency and locks.
- **Secrets:** no API keys in model payloads or model cards.
- **Audit:** every save/promote/delete writes an immutable event with actor, timestamp, model id, version, and reason.
- **PII:** providers exclude or hash email/phone/name by default; the model card records `pii_flags`; protected features are excluded from explanations.
- **Retention:** models and evaluation runs follow the site's retention setting; uninstall removes payloads only when data deletion is opted in.

### 28.3 Multi-tenant isolation

WordPress: per-site CPT rows; cache keys include the blog id; no network-shared models in v1.

Laravel: `tenant_id` on models, aliases, and jobs; a global scope enforces the current tenant; promotion and prediction resolve the tenant before the model id. A model id from another tenant must return `not_found`, not `forbidden`, to avoid id enumeration.

### 28.4 Audit and model cards as governance artifacts

The audit event and the model card are the two cheapest credible governance artifacts. They are generated automatically; manual authoring is a fallback, not the process. This aligns with the NIST AI RMF and ISO/IEC 42001 documentation expectations already recorded in the research appendix.

---

## 29. Reliability, SLOs, and failure modes

### 29.1 Failure matrix

| Condition | Detection | Behaviour | Recovery |
|---|---|---|---|
| RabbitMQ down | `is_available()` false | Publish skipped; Action Scheduler/Laravel queue runs the job | Broker returns; heartbeat resumes |
| Worker down | Heartbeat older than 180 s | Adapter stops suppressing AS; jobs run there | Worker restarts; heartbeat resumes |
| Worker crash mid-job | `running` row with no heartbeat | Job retried by AS/queue; idempotency guard skips if completed | Inspect `failed` job |
| Model store unavailable | DB error | Predict returns `ml_model_store_unavailable`; domain tool falls back | DB recovers; cached champion serves if present |
| Corrupt artifact | Hash/schema failure | `ml_model_corrupt`; no prediction | Promote previous champion |
| OOM | Worker exits | Message dead-lettered; job `failed` | Reduce caps or raise memory; retry |
| Queue backlog | Depth/age SLO | Alert; scale workers | Drain |
| Stale champion | Drift report | Warning + eval gate | Retrain or roll back |
| Duplicate delivery | Job status `completed` | Ack and skip | None needed |
| Partial batch | Chunk error | Return successful prefix + error; do not mark complete | Retry failed chunk |

### 29.2 SLOs (directional; validate in Phase 0 benchmark)

| SLO | Target |
|---|---|
| Inline predict p95 (≤1k rows, cached linear model) | ≤ 150 ms |
| Inline predict p95 (KNN 10k rows) | ≤ 750 ms |
| Train logistic 50k × 50 | ≤ 5 min |
| Train random forest 50 trees, 50k × 50 | ≤ 15 min |
| Queue age p95 | ≤ 10 min |
| Training failure rate (excluding validation) | < 1% |
| Drift evaluation freshness | ≤ 24 h |
| Champion rollback time | < 5 min |

### 29.3 Capacity and budgets

Budgets are enforced by `MlBudget` and surfaced in the error:

| Algorithm | Dominant cost | Practical cap |
|---|---|---|
| Linear/logistic | `n·p²` (normal equations) | 50k × 100 |
| KNN | `n·d` per query, `n·d` storage | 10k × 100 |
| SVM (RBF) | `n²` kernel matrix | 2k rows |
| Decision tree | `n·p·log n` per level | 100k × 100, depth 12 |
| Random forest | trees × tree cost | 100 trees, 50k rows |
| Naive Bayes | `n·p` per class | 100k × 200 |
| K-means | `n·k·d·iter` | 100k rows, k ≤ 20 |

If a request exceeds a cap, refuse before allocating. A refusal is cheaper than an OOM that kills the worker.

### 29.4 Observability

Emit, at minimum:

- `ml.train.started/completed/failed` with algorithm, rows, features, duration, model id.
- `ml.predict` with model id, rows, duration, cache hit/miss.
- `ml.model.promoted/rolled_back` with actor.
- `ml.drift.detected` with feature count and max PSI.
- `ml.queue.depth` and `ml.queue.age` (worker scrape or admin widget).
- `ml.cache.hit_rate`.

WordPress writes to the existing logger/metric event store. Laravel writes to logs/events and exposes Horizon metrics. Do not add a new telemetry backend.

---

## 30. Revised delivery plan

### 30.1 New epics

| Epic | Scope | Depends on |
|---|---|---|
| **E8 — Shared runtime service** | `MlService`, request/result VOs, budget, cache contracts, async surface, `ml_job_status` | E0–E4 |
| **E9 — WordPress production profile** | Payload spill table, cache adapter, providers, job dispatcher, model screen, scheduled retraining | E8 |
| **E10 — Laravel production profile** | `LaravelModelStore`, migrations, jobs, schedule, policy, commands, Testbench tests | E8 |
| **E11 — Queue/runtime hardening** | RabbitMQ contract + ML consumer + heartbeat + idempotency (contract and worker **done**; deployment/docs pending) | E8 |
| **E12 — Governance and observability** | Model cards, drift report, audit events, SLO hooks, docs | E8–E10 |

### 30.2 Updated dependency graph

```mermaid
flowchart TD
    E0[E0 Foundation] --> E1[E1 Estimators]
    E1 --> E2[E2 Serialization]
    E2 --> E3[E3 Pro tools]
    E0 --> E4[E4 Evaluation]
    E4 --> E3
    E3 --> E5[E5 Harness]
    E3 --> E6[E6 Domain migrations]
    E3 --> E8[E8 Shared MlService]
    E8 --> E9[E9 WordPress profile]
    E8 --> E10[E10 Laravel profile]
    E8 --> E11[E11 Queue hardening]
    E8 --> E12[E12 Governance]
    E5 --> E12
    E9 --> E12
    E10 --> E12
```

### 30.3 Estimates

| Epic | Effort |
|---|---|
| E8 — Shared runtime service | 6–8 days |
| E9 — WordPress production profile | 5–7 days |
| E10 — Laravel production profile | 6–9 days |
| E11 — Queue hardening (remaining) | 1–2 days |
| E12 — Governance + observability | 5–7 days |
| **Additional total** | **23–33 days (~5–7 weeks)** |

The original engine work remains 48–65 days. The full programme is therefore ~71–98 days, but E8/E10 can ship behind flags and do not block the already-merged tools.

### 30.4 Additional PRs

| PR | Contents | Review focus |
|---|---|---|
| 11 | `MlService`, request/result VOs, budget, cache contracts, `ml_job_status` | Contract purity; no framework leakage |
| 12 | WordPress payload table, cache adapter, providers, job dispatcher | Migration safety; cache invalidation |
| 13 | Laravel store, migrations, jobs, schedule, policy, commands, Testbench tests | Retry/timeout/unique semantics; tenant isolation |
| 14 | RabbitMQ ML consumer, heartbeat, idempotency, deployment docs | Message compatibility; DLQ behaviour |
| 15 | Model cards, drift, audit, SLO hooks, docs | Redaction; governance completeness |

### 30.5 File manifest additions

`lib/core`:

| File | Purpose |
|---|---|
| `src/Application/Ml/MlService.php` | Shared orchestrator |
| `src/Domain/Ml/ValueObject/TrainingRequest.php` | Training input |
| `src/Domain/Ml/ValueObject/PredictionRequest.php` | Predict input |
| `src/Domain/Ml/ValueObject/EvaluationRequest.php` | Evaluate input |
| `src/Domain/Ml/ValueObject/TrainingResult.php` | Training output |
| `src/Domain/Ml/ValueObject/PredictionResult.php` | Predict output |
| `src/Domain/Ml/ValueObject/MlBudget.php` | Caps |
| `src/Domain/Ml/ValueObject/ModelCard.php` | Governance record |
| `src/Domain/Ml/ValueObject/DatasetProfile.php` | Data diagnostics |
| `src/Domain/Ml/ValueObject/DriftReport.php` | Drift output |
| `src/Domain/Ml/Service/ResourceGuard.php` | Cap enforcement |
| `src/Domain/Ml/Service/BatchPredictor.php` | Chunked predict |
| `src/Domain/Ml/Service/Calibration/PlattCalibrator.php` | Sigmoid calibration |
| `src/Domain/Ml/Service/Calibration/IsotonicCalibrator.php` | Isotonic calibration |
| `src/Domain/Ml/Service/Calibration/CalibrationReport.php` | Brier/log-loss/ECE |
| `src/Domain/Ml/Service/Explain/*.php` | Explanations |
| `src/Domain/Ml/Service/Drift/*.php` | Drift metrics |
| `src/Domain/Ml/Exception/ResourceLimitException.php` | Cap refusal |

`lib/wordpress-adapter`:

| File | Purpose |
|---|---|
| `src/Adapter/MlPayloadStore.php` | Large payload table |
| `src/Adapter/MlArtifactCache.php` | Object cache |
| `src/Adapter/MlTrainingData.php` | Row source |
| `src/Adapter/MlMetricSink.php` | Metric events |

Pro addon:

| File | Purpose |
|---|---|
| `includes/ml/class-wp-mcp-ai-ml-job-dispatcher.php` | Async + idempotency |
| `includes/tools/analytics/class-wp-mcp-ai-tool-ml-job-status.php` | Job polling |
| `includes/ml/providers/class-wp-mcp-ai-ml-inventory-provider.php` | Inventory features |
| `includes/ml/class-wp-mcp-ai-ml-model-screen.php` | Admin list/promote/rollback |

`lib/laravel-adapter`:

| File | Purpose |
|---|---|
| `src/Adapter/LaravelModelStore.php` | Eloquent store |
| `src/Models/MlModel.php` | Model |
| `src/Models/MlModelAlias.php` | Alias |
| `database/migrations/*_create_ml_tables.php` | Schema |
| `src/Jobs/TrainModelJob.php` | Training |
| `src/Jobs/EvaluateModelJob.php` | Evaluation |
| `src/Jobs/BatchPredictJob.php` | Batch predict |
| `src/Jobs/RetrainModelJob.php` | Scheduled retrain |
| `src/Policies/MlModelPolicy.php` | Authorisation |
| `src/Console/Commands/Ml*.php` | CLI |

### 30.6 Updated definition of done

Add to §16:

- [ ] `MlService` lives in `lib/core` and has no WordPress/Laravel imports.
- [ ] Training defaults to temporal/group splits when the keys are present; random is an explicit opt-out.
- [ ] Every classification model exposes calibrated probabilities and a documented threshold.
- [ ] Every model has a generated model card and an audit trail.
- [ ] Model payloads above 256 KB spill to the payload table; above 8 MB are refused.
- [ ] Champion and artifact caches are invalidated on save/promote/delete.
- [ ] `ml_train`/`ml_evaluate` support async with idempotency and `ml_job_status`.
- [ ] RabbitMQ accepts both message shapes; class handlers dead-letter; duplicate jobs are skipped.
- [ ] Laravel has a working `ModelStoreInterface` binding, migrations, jobs, schedule, policy, and Testbench tests.
- [ ] Failure modes return stable codes and never leave a half-written champion.
- [ ] SLO hooks emit train/predict/promote/drift events.

---

## 31. Acceptance test matrix (Part II)

| Area | Test | Assertion |
|---|---|---|
| MlService | `lib/core/tests/Unit/Application/Ml/MlServiceTest.php` | No framework imports; train/predict/evaluate round-trip with fakes |
| Budget | `ResourceGuardTest` | Each cap refuses with the right code before allocation |
| Split policy | `SplitPolicyTest` | `time_key` forces temporal; `entity_key` forces group; explicit opt-out recorded |
| Leakage | `LeakageDetectorTest` | Target/duplicate/future/ID warnings fire |
| Calibration | `CalibrationTest` | Probabilities sum to 1; Brier/ECE finite; sigmoid monotonic |
| Explain | `ExplainTest` | Protected features excluded; permutation budget respected |
| Drift | `DriftTest` | PSI 0 for identical windows; PSI rises for shifted data |
| Payload spill | `MlModelStoreTest` | 300 KB artifact lands in payload table; 9 MB refused |
| Cache | `MlArtifactCacheTest` | Promote invalidates alias + artifact keys |
| Async | `MlJobDispatcherTest` | Duplicate idempotency key returns the same job |
| Job status | `MlJobStatusToolTest` | Payload redacted; progress/stage surfaced |
| RabbitMQ | `test-rabbitmq-client.php` | Canonical + legacy shapes normalize; class handlers rejected; ML queues declared |
| Worker | `test-queue-worker-normalize.php` | `{handler,payload}` executes; completed job skipped; failure nacks |
| Laravel store | `LaravelModelStoreTest` | Version increment; alias atomic; tenant isolation |
| Laravel jobs | `TrainModelJobTest` | `Queue::fake()` + middleware assertions; timeout/backoff |
| WP tools | `test-ml-tools.php` | Canonical envelope; capability denial; unavailable reasons |
| Governance | `ModelCardTest` | Required sections present; PII flags; no payload leakage |

Tolerance and determinism policies from §12 apply unchanged.

---

## 32. Open questions (revised)

| # | Question | Default if unanswered |
|---|---|---|
| 1 | Is the intended Hermes an external agent runtime or only the LLM model IDs? | Treat as external MCP client; add no integration |
| 2 | Should a Velocity/Node inference sidecar be built for T3? | No; revisit only if T2 misses SLOs |
| 3 | Is 8 MB the right hard ceiling for a model payload? | Yes; filterable |
| 4 | Should prediction be relaxed below `manage_options`? | No; keep `manage_options` |
| 5 | Should calibration default to isotonic above 1,000 rows? | Yes, with sigmoid fallback |
| 6 | Should promotion require a human approver? | Yes for `champion`; automated for `candidate` |
| 7 | Should WordPress share models across a multisite network? | No in v1; per-site |
| 8 | Should Laravel tenant models be shareable? | Only via an explicit `global` tenant |

---

## 33. Updated implementation status (post-hardening)

| Item | Status | Evidence |
|---|---|---|
| 8 estimators + preprocessing + metrics | ✅ Complete | `lib/core` tests |
| JSON serializer + CPT model store | ✅ Complete | `JsonModelSerializer`, `MlModelStore` |
| Four Pro tools + `data_analytics` tagging | ✅ Complete | `addons/pro/includes/tools/analytics/` |
| Harness suite + tool-scorer filter | ✅ Complete (opt-in) | `ml-model-quality`, `wp_mcp_ai_harness_tool_score` |
| Domain migrations (segmentation, forecast, churn) | ✅ Complete | Additive fields + legacy fallbacks |
| RabbitMQ message contract | ✅ Complete | Canonical + legacy keys; priority/ML routing |
| RabbitMQ worker dual-shape + idempotency | ✅ Complete | `bin/queue-worker.php` |
| Heartbeat-aware AS suppression | ✅ Complete | `QueueClient::isDedicatedQueueWorkerActive()` |
| ML exchange/queues + `--queue` | ✅ Complete | `wp_mcp_ai.ml`, `ml.train|evaluate|predict|retrain` |
| Shared `MlService` extraction | ☐ Not started | Pro service still owns orchestration |
| Async tools + `ml_job_status` | ☐ Not started | — |
| Cache adapter + invalidation | ☐ Not started | — |
| Payload spill table | ☐ Not started | CPT ceiling still implicit |
| Laravel store/jobs/schedule | ☐ Not started | No `ModelStoreInterface` binding |
| Model cards + drift + audit | ☐ Not started | — |
| Temporal split enforcement in `ml_train` | ☐ Not started | Tool still uses random split |
| `docs/tool-reference.md` + operator guide | ☐ Not started | — |

### Validation snapshot (this loop)

- `php -l` clean on all changed PHP files.
- `phpcs.xml.dist` clean on `includes/class-wp-mcp-ai-rabbitmq-client.php`, `bin/queue-worker.php`, `tests/test-rabbitmq-client.php`, `lib/wordpress-adapter/src/Adapter/QueueClient.php`.
- RabbitMQ contract smoke: 17/17 assertions (canonical shape, legacy shape, class-handler rejection, priority routing, ML queues, consumable set).
- Plugin PHPUnit was not runnable locally (root `vendor/` lacks PHPUnit); the new tests are written for CI.

---

## Appendix C — RabbitMQ message examples

**Accepted canonical tool message**

```json
{
  "schema_version": 1,
  "kind": "tool",
  "job_id": "job_abc",
  "tool_name": "ml_predict",
  "handler": "ml_predict",
  "arguments": { "model_id": "churn-model", "rows": [{ "recency_days": 30 }] },
  "payload": { "model_id": "churn-model", "rows": [{ "recency_days": 30 }] },
  "context": { "user_id": 7 },
  "priority": "normal"
}
```

**Accepted legacy adapter message**

```json
{
  "job_id": "job_legacy",
  "handler": "customer_segmentation_ml",
  "payload": { "k": 3 },
  "user_id": 7
}
```

**Rejected class-handler message (dead-lettered)**

```json
{
  "job_id": "job_class",
  "handler": "Nvoos\\Core\\Jobs\\DatabaseExportHandler",
  "payload": { "connection": "default" }
}
```

**ML job message**

```json
{
  "schema_version": 1,
  "kind": "tool",
  "job_id": "job_ml",
  "tool_name": "ml_train",
  "arguments": { "algorithm": "logistic_regression", "name": "churn-model" },
  "context": { "user_id": 7 },
  "priority": "async",
  "operation": "train"
}
```
