# 176 — Classical ML Engine: Implementation Plan

| Field | Value |
|---|---|
| **Status** | Proposed |
| **Date** | 2026-12-02 |
| **Depends on** | [`176-classical-ml-engine-gap-analysis-proposal.md`](176-classical-ml-engine-gap-analysis-proposal.md) |
| **Research** | [`176-classical-ml-engine-gap-analysis-research.md`](176-classical-ml-engine-gap-analysis-research.md) |
| **Scope** | `lib/core`, `lib/wordpress-adapter`, Pro addon, harness/eval integration |
| **Target** | 8 classical algorithms + preprocessing + metrics + persistence + 4 tools |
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

```text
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

```text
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

```text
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

```text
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

```text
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

```text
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

```text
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

```text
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

```text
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

## 21. Implementation status (2026-12-02)

| Epic | Status | Notes |
|---|---|---|
| 0 — Foundation | **Complete** | Contracts, value objects, math, preprocessing, splits, metrics, CV |
| 1 — Estimators | **Complete** | All eight algorithms with unit tests and import/export |
| 2 — Serialization + store | **Complete** | JSON serializer + CPT-backed `MlModelStore` with aliases; payloads over 256 KB spill to `wp_mcp_ai_ml_payloads`, over 8 MB are rejected with `ml_model_too_large` |
| 3 — Pro service + tools | **Complete** | `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models`, `ml_job_status`, `data_analytics` tagging; the Pro service delegates to the shared `MlService` and forwards calibration, explanations, and evaluation v2 fields; async training runs through the E11 RabbitMQ consumer |
| 4 — Evaluation + explainability | **Complete (engine)** | Metrics, CV, Platt/isotonic calibration, calibration reports, native/permutation explainability, and model-card PII redaction are implemented in `lib/core` and surfaced through `MlService` |
| 5 — Harness integration | **Complete (implementation)** | `ml-model-quality` suite, run store, regression detector, the opt-in tool-scorer filter, the PSI drift detector, drift metric-store wiring (`ml.drift.psi`), drift actions, SLO timings, the master switch, a promotion gate (structural/PII/marginal-gain admission + eval-history verification + learning log), a gate-safe rollback mode that re-admits the previous model and keeps it in the admitted map, the admission-gated `tool-scorer` alias check, and the opt-in weekly automatic outcome trainer are implemented; the pilot's “beats the heuristic on a held-out window” success criterion is an operational evaluation, not remaining code |
| 6 — Domain migrations | **Complete** | Segmentation and revenue forecasting use the engine; churn uses a stored `churn-model` when present and a calibrated scorecard otherwise; `inventory_forecast` keeps its deterministic path and adds an opt-in `model_based` seasonal regression block behind `wp_mcp_ai_inventory_forecast_model`. The CRM training-data provider (`crm_deals`) joins closed deals to leads through all three legacy link keys, so no migration item remains |
| 7 — Docs + release | **Complete** | Folder READMEs, this plan, `docs/reference/tools/tool-reference.md` (ML engine section), and `docs/operations/ml-engine-operator-guide.md` are current; the RabbitMQ consumer runbook covers deployment and DLQ handling |

### Validation snapshot

- `lib/core`: 5,595 tests / 28,944 assertions, PHPStan level 8 clean, PSR-12 clean on changed files.
- New ML tests: service, value objects, calibrators, drift, leakage, explainer, plus the model-card PII redaction case.
- WordPress profile: payload spill table, request-scoped artifact cache, metric sink, async job dispatcher, `ml_job_status`, read-only order/inventory/metric training-data providers, and the read-only ML Models admin screen implemented; adapter and Pro tests added (`addons/pro/tests/test-ml-tools.php`).
- Release hardening (E12): `wp_mcp_ai_ml_enabled` master switch on the service and tools, SLO timings (`wp_mcp_ai_ml_slo`) on train/predict/evaluate success and failure, model-card PII redaction, a drift monitor that records `ml.drift.psi` and fires `wp_mcp_ai_ml_drift_detected` / `wp_mcp_ai_ml_drift_alert`, and the opt-in inventory `model_based` block with a golden flat-sales test (`addons/pro/tests/test-inventory-forecast-model.php`).
- Epic 5 close-out (E13): `WP_MCP_AI_ML_Promotion_Gate` (structural/PII/marginal-gain admission, eval-history verification, admitted-alias map, promotion learning log), `WP_MCP_AI_ML_Outcome_Trainer` (weekly opt-in, lock-guarded, `wp_mcp_ai_ml_outcome_training_min_rows`), the harness bridge promoted through the gate, and the admission-gated `tool-scorer` alias check (`wp_mcp_ai_ml_tool_scorer_require_admission`). Tests: `test-ml-promotion-gate.php`, `test-ml-outcome-trainer.php`.
- Epic 6 close-out (E14): `WP_MCP_AI_ML_CRM_Provider` (`crm_deals`) builds a supervised win/loss dataset from closed deals, resolving `_lead_id` / `lead_id` / `_deal_lead_id` and the legacy amount/stage/probability/close-date keys; open deals are excluded and no identity columns are emitted. Test: `test-ml-crm-provider.php`.
- E11 RabbitMQ: dedicated `ml.training` queue (6 h TTL, dead-letter to `wp_mcp_ai.deadletter`), `bin/ml-worker.php` consumer, shared queue-message normaliser, and `docs/operations/rabbitmq-ml-consumer.md`.
- Laravel profile (E10): `nvoos_ml_models` + `nvoos_ml_aliases` migrations, tenant-scoped `EloquentMlModelStore`, `TrainMlModelJob`, `MlModelPolicy`, and four Artisan commands, bound in `NvoosServiceProvider`. `lib/laravel-adapter` suite: 794 tests / 4,098 assertions.
- Pro ML files: WPCS clean (remaining warnings in `inventory_forecast` are pre-existing direct-query advisories on the legacy sales-history query).
- Harness smoke: cold-start and regression paths verified against the real run store and detector.
- Migration smoke: engine-backed forecast metrics, segmentation diagnostics, scorecard monotonicity, and inventory model/legacy agreement verified.
- Rollback verified: `WP_MCP_AI_ML_Promotion_Gate::rollback()` re-runs structural/PII admission, skips the marginal-gain and eval-history gates, updates the admitted-alias map, logs `rollback`, and is covered by `test_rollback_restores_previous_model`; `wp_mcp_ai_ml_enabled` remains the flag-off rollback. Release note lives in `CHANGELOG.md` under `[Unreleased]`.
- Remaining programme work: the tool-scorer pilot's held-out performance evaluation before enabling it in production. All planned code slices (Epics 0–7) are implemented.
