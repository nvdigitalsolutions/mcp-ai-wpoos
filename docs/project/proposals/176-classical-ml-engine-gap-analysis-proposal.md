# 176 — Classical ML Engine: Comprehensive Gap Analysis & Proposal

| Field | Value |
|---|---|
| **Status** | Proposed |
| **Date** | 2026-12-02 |
| **Scope** | Base plugin + Pro addon (`lib/core`, `includes/`, `addons/pro/`) |
| **Subject** | The 8 core classical ML algorithms: linear regression, logistic regression, decision trees, random forest, KNN, SVM, K-means, naive Bayes |
| **Decision requested** | Approve a shared classical-ML **engine** (not a new toolkit) and its integration points |
| **Research** | [`176-classical-ml-engine-gap-analysis-research.md`](176-classical-ml-engine-gap-analysis-research.md) |
| **Implementation plan** | [`176-classical-ml-engine-implementation-plan.md`](176-classical-ml-engine-implementation-plan.md) |

---

## 1. Executive summary

NV oOS already ships **two** of the eight algorithms, but both are implemented **inside individual tools**, not as shared, tested, reusable capabilities:

- **K-means** — inline in `customer_segmentation_ml` (random init, min-max scaling, 100 iterations).
- **Linear regression** — inline in `revenue_forecast` (closed-form OLS with prediction intervals).

The other six — **logistic regression, decision trees, random forest, KNN, SVM, naive Bayes** — do not exist anywhere in the base or Pro tree. Churn "prediction" is a hand-weighted scorecard (40/30/20/10), not a fitted model.

Meanwhile the plugin has built a **genuinely strong evaluation and governance substrate** for agent artifacts: eval suites, run stores, regression detection, reward functions, shadow/admission/verification gates, and a metric event store. That substrate is the right place to **evaluate and promote** models — but it is not the place to **implement** them.

**Recommendation in one sentence:** build a shared classical-ML **engine** in `lib/core` with a scikit-learn-shaped `fit/predict/score` contract, expose only a thin generic tool surface under the existing `data_analytics` toolkit, let domain tools call the engine in-process, and use the existing harness/eval suite as the model evaluation and promotion plane.

**Explicitly rejected:** putting algorithms in the orchestration toolkit, creating a 13th top-level toolkit, or adding a Python runtime dependency.

---

## 2. Method and evidence base

This analysis used four inputs:

1. **Static repo scan** of `lib/core/src`, `includes/`, and `addons/pro/includes/` for algorithm names, estimator patterns, model storage, and evaluation hooks.
2. **Code reading** of the three ML-adjacent analytics tools, the forecast tool, and the measurement/harness classes.
3. **Architecture reading** of the toolkit registry, toolkit metadata mapping, Pro module registry, and Pro tool registration path.
4. **External research** on estimator API design, model registries, lifecycle standards, metrics, cluster validation, small-data validation, and drift monitoring. Sources and their status (normative vs. de facto vs. vendor) are catalogued in the companion research file.

Claims about the repo cite file paths and line ranges where useful. Claims about external practice cite the research file.

---

## 3. Current state

### 3.1 The three layers that already exist

| Layer | Location | Role | Evidence |
|---|---|---|---|
| **Capability engine** | `lib/core/src/{Application,Domain,Infrastructure,Support}` (`Nvoos\Core\` PSR-4) | Framework-agnostic logic reused by WordPress and Laravel runtimes | `lib/core/composer.json:30` |
| **Tool surface** | `includes/tools/*`, `addons/pro/includes/tools/<toolkit>/*` | MCP adapters implementing `WP_MCP_AI_Tool_Interface` et al. | e.g. `class-wp-mcp-ai-tool-churn-prediction.php:32` |
| **Categorisation / packaging** | `includes/class-wp-mcp-ai-toolkit-registry.php`; `includes/toolkit-metadata-mapping.php`; Pro toolkit folders | Discovery labels and installable bundles with toggles | `data_analytics` at `class-wp-mcp-ai-toolkit-registry.php:97`; `TOOLKIT_DATA_ANALYTICS` at `includes/domain/class-wp-mcp-ai-toolkit-constants.php:52` |

A **toolkit is a tag, not a code owner.** `WP_MCP_AI_Toolkit_Registry::get_toolkit_tools()` reads `get_definition()['toolkit']` from each tool. Pro toolkit folders are packaging units gated by settings (e.g. `enable_analytics_toolkit` at `addons/pro/includes/tools/analytics/init.php:22`).

### 3.2 What exists today

| Tool | Slug | What it actually computes | Real ML? |
|---|---|---|---|
| Customer Segmentation | `customer_segmentation_ml` | K-means over RFM-style features; min-max scaling; Euclidean distance; random centroid init; ≤100 iterations | **Partial** — Lloyd's algorithm only |
| Revenue Forecast | `revenue_forecast` | Simple OLS, moving average, seasonal method; z-score prediction intervals | **Partial** — univariate OLS only |
| Churn Prediction | `churn_prediction` | Weighted scorecard: recency 40, frequency 30, engagement 20, value 10 | **No** — heuristic, not fitted |
| Cohort Analysis | `cohort_analysis` | Retention/cohort aggregation | Descriptive |
| Funnel Analysis | `funnel_analysis` | Stage conversion rates | Descriptive |
| Attribution Modeling | `attribution_modeling` | Multi-touch attribution rules | Descriptive |
| Inventory Forecast | `inventory_forecast` | Average daily sales × velocity multiplier; reorder point = lead-time demand + safety stock | **No** — deterministic formula |
| Analyze Data Patterns | `analyze_data_patterns` | Mean/median/trend/frequency/correlation/outliers | Descriptive statistics |
| Tool Chain Predictor | service | Historical pattern frequency + hardcoded 0.3/0.4/0.3 confidence blend | **No** — not fitted |
| Tool Router Harness | service | Weighted sum over capability flags, reliability, preferences | Heuristic, with an explicit hook for a learned model |

Useful adjacent compute islands: `calculate_erlang_c` (queueing theory), `matrix_operations` (math toolkit), and the TF-IDF/BM25 relevance trait (`includes/traits/trait-wp-mcp-ai-relevance-search.php`).

### 3.3 Data and label assets already available

These are the ingredients a fitted model needs, and they already exist:

| Asset | Class | What it provides |
|---|---|---|
| Eval run history | `WP_MCP_AI_Eval_Run_Store` | Per-suite pass/error/abstention summaries, capped at 100 runs |
| Regression detection | `WP_MCP_AI_Eval_Regression_Detector` | Baseline comparison with absolute rate deltas |
| Eval suites | `WP_MCP_AI_Eval_Suite_Registry` | Suite registration via `wp_mcp_ai_register_eval_suites` |
| Reward functions | `WP_MCP_AI_Reward_Function_Registry` | Reward definitions with mandatory anti-gaming counter-metrics |
| Tool acceptance | `WP_MCP_AI_Tool_Chain_Acceptance_Tracker` | Accepted/executed chain outcomes |
| Metric time series | `WP_MCP_AI_Metric_Event_Store` | Custom table `{prefix}mcp_ai_metric_events` (metric_id, value, type, unit, privacy, recorded_at, context) |
| Artifact lifecycle | `WP_MCP_AI_Artifact_*` | Population → shadow → admission → verification → deploy → learning log |
| Commerce/CRM records | WooCommerce orders, CRM CPTs | Features and labels for business models |

### 3.4 The seam already left open

`includes/harness/class-wp-mcp-ai-tool-router-harness.php:12` states:

> *"The score is exposed through the `wp_mcp_ai_harness_tool_score` filter so the Pro addon can swap in a learned model (e.g. logistic regression over eval-harness outcomes) without touching the base implementation."*

The base implementation's own authors anticipated a fitted scorer. That is the **first production consumer** for the engine described here.

---

## 4. Algorithm-by-algorithm gap matrix

Legend: **Status** = current presence; **Severity** = production impact of the gap.

| # | Algorithm | Status | Where | What exists | Critical gaps | Severity |
|---|---|---|---|---|---|---|
| 1 | **Linear regression** | Partial | `revenue_forecast` | Univariate OLS; slope/intercept; residual standard error; z-based prediction interval | No multivariate or regularised form; no R²/MAE/RMSE; no train/test split; `n < 3` unguarded; interval denominator uses `Σx²` instead of centred `Sxx`; no feature scaling | **High** |
| 2 | **Logistic regression** | Absent | — | — | Entire estimator: IRLS/gradient descent, L2, class weights, sigmoid stability, probability calibration, threshold selection, AUC | **Critical** |
| 3 | **Decision trees** | Absent | — | — | CART split search, Gini/entropy, depth and leaf constraints, pruning, missing-value policy, feature importance | **High** |
| 4 | **Random forest** | Absent | — | — | Bagging, feature subsampling, OOB scoring, seeded RNG, importance aggregation, serialisation size | **High** |
| 5 | **K-nearest neighbours** | Absent | — | — | Distance metrics, k selection, weighted voting, scaling, tie policy, efficient search, O(n²) ceiling | **Medium** |
| 6 | **Support vector machine** | Absent | — | — | Linear + RBF kernels, SMO/subgradient training, C/gamma, multiclass strategy, probability calibration | **Medium** |
| 7 | **K-means** | Partial | `customer_segmentation_ml` | Lloyd's algorithm; random init; min-max; Euclidean; ≤100 iterations | No k-means++; single restart; no inertia/silhouette; no elbow/k selection; no empty-cluster reseed; no seed; `array_search` in update loop makes it O(n²); min-max sensitive to outliers | **High** |
| 8 | **Naive Bayes** | Absent | — | — | Gaussian and multinomial variants, Laplace smoothing, log-space computation, priors, zero-variance handling | **Medium** |

### 4.1 Coverage score

- **Fully implemented and production-grade:** 0 / 8
- **Partially implemented:** 2 / 8 (25%)
- **Absent:** 6 / 8 (75%)
- **Shared implementation:** 0 / 8 (both existing implementations are tool-local)
- **With evaluation metrics:** 0 / 8
- **With reproducible seeds:** 0 / 8
- **With persisted/versioned artifacts:** 0 / 8 (no model storage exists)

### 4.2 Specific correctness findings in existing code

**K-means** (`addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-customer-segmentation-ml.php`):

- `array_rand()` initialisation can pick adjacent/duplicate-region centroids; no k-means++ spreading.
- A single restart means results vary run to run and may land in a poor local optimum.
- The update step calls `array_search()` per point per cluster, yielding roughly O(n²·k·iterations).
- Returns assignments only — no centroids, inertia, or quality score, so callers cannot judge whether the segmentation is meaningful.
- Min-max normalisation is outlier-sensitive; standardisation is the safer default for distance-based clustering.
- No `k` guidance: the tool accepts `k` but never computes elbow or silhouette to validate it.

**Linear regression** (`addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-revenue-forecast.php`, `forecast_linear_regression()`):

- Prediction-interval denominator uses `Σx²`; the correct term is the centred sum of squares `Sxx = Σ(x − x̄)²`. The interval is therefore mis-sized, increasingly so as the mean of the index grows.
- `std_error = sqrt(Σr² / (n − 2))` divides by zero for `n ≤ 2` and can produce `sqrt` of a negative value.
- No `R²`, MAE, RMSE, or residual diagnostics, so the caller cannot tell whether a linear fit is appropriate.
- No train/test split or cross-validation; the same points are used to fit and to report intervals.

**Churn** (`churn_prediction`):

- The 40/30/20/10 weights are hardcoded, unvalidated, and uncalibrated.
- The output is an ordinal score, not a probability; thresholds (40/60/80) are arbitrary.
- No feature importance, no holdout, no drift tracking.

These are not arguments for patching three tools. They are arguments for one tested engine.

---

## 5. Cross-cutting capability gaps

These gaps apply to every algorithm, which is why fixing them per-tool would duplicate work.

| # | Gap | Current state | Consequence | Target |
|---|---|---|---|---|
| G1 | **Estimator contract** | None; each tool invents its own shape | No composition, no swapping, no generic evaluator | `fit/predict/score` + `get_params/set_params`, per scikit-learn convention |
| G2 | **Preprocessing pipeline** | Ad-hoc min-max in one tool | Leakage, inconsistent scaling, no encoding/imputation | `Preprocessor` + `Pipeline` fitted on train only |
| G3 | **Evaluation layer** | None | Cannot answer "is this model good?" | Regression + classification + clustering metrics, confusion matrix, ROC/PR, CV |
| G4 | **Reproducibility** | No seed control | Same input, different clusters | Seeded RNG; seed stored in artifact |
| G5 | **Model persistence & registry** | None | Models cannot be reused, compared, rolled back | Serializer + model store + version/alias |
| G6 | **Data leakage controls** | None | Forecasts and scores look better than they are | Temporal splits; fit transforms on train only |
| G7 | **Class imbalance** | None | Churn/fraud models predict the majority class | Class weights, stratified splits, PR-AUC |
| G8 | **Explainability** | None | Business users cannot trust or act on scores | Coefficients, feature importance, per-prediction contributors |
| G9 | **Drift monitoring** | Metric store exists but no model hooks | Silent degradation after behaviour changes | Prediction-distribution + realised-performance monitors |
| G10 | **Scale guardrails** | None | Pure-PHP O(n²) paths can exhaust request time | Row/feature ceilings, chunking, documented limits |
| G11 | **Governance** | Harness governance exists for artifacts, not numeric models | No model card, provenance, or PII record | Model card per artifact; PII/consent fields |
| G12 | **Tool surface & tagging** | Analytics tools do not declare `toolkit` in `get_definition()` and are absent from `toolkit-metadata-mapping.php` | They may not surface under `data_analytics` discovery | Add `toolkit => data_analytics` + mapping entries |
| G13 | **Duplicated math** | Euclidean distance and min-max live inside single tools | Divergence and repeated bugs | Shared `Math\Distance`, `Math\Stats`, `Math\Matrix` |
| G14 | **Label re-use** | Eval/acceptance/reward data is not used for learning | Wasted signal; heuristics stay hardcoded | Training-data adapters over existing stores |

---

## 6. Standards mapping

Full citations and source status are in the companion research file. This table maps the standard to the gap.

| Standard / practice | Type | What it expects | NV oOS today | Gap |
|---|---|---|---|---|
| **scikit-learn estimator API** | De facto | `fit`, `predict`, `score`; mixins provide defaults; `get_params`/`set_params`; unsupervised `fit` accepts `y=None` | No shared contract | G1 |
| **scikit-learn metrics** | De facto | Accuracy, precision, recall, F1, ROC-AUC; MAE, MSE, RMSE, R² | None | G3 |
| **CRISP-DM** | De facto lifecycle | Business understanding → data understanding → preparation → modelling → evaluation → deployment | Tools begin at "modelling" | Lifecycle gap |
| **MLflow Model Registry** | De facto | Versioned models, aliases (e.g. `@champion`), auditable promotion | No registry | G5 |
| **Model Cards** | De facto / emerging regulation | Intended use, factors, metrics, ethical considerations, caveats | None | G11 |
| **NIST AI RMF 1.0** | Normative (voluntary US) | Govern, Map, Measure, Manage | Harness covers prompts/artifacts; not numeric models | Partial G11 |
| **ISO/IEC 42001:2023** | Normative | AI management system, documented technical controls | Partial | G11 |
| **EU AI Act Annex IV** | Normative (if high-risk) | Technical documentation for each AI system | None | G11 |
| **k-means++ / silhouette** | Academic + de facto | Careful seeding; internal validation before trusting `k` | Random seeding; no validation | Algorithm 7 |
| **Small-data validation** | Academic | Prefer k-fold/LOOCV over a single small holdout | No splits at all | G3, G6 |
| **Drift monitoring** | Practitioner + vendor | Monitor inputs, prediction distribution, then realised performance | Metric store only | G9 |
| **Rubix ML / PHP-ML** | Vendor ecosystem | 40+ algorithms with ETL/training/CV in PHP | Custom inline code | Build-vs-buy decision |

**Build-vs-buy note.** Rubix ML is a mature MIT-licensed PHP library with 40+ algorithms. It is a legitimate alternative to a first-party engine. The recommendation here is still first-party for four reasons: (a) `lib/core` must remain framework-agnostic and its dependency surface is deliberately small; (b) WordPress shared hosting often cannot run Composer-installed extensions or large dependency trees; (c) the plugin needs canonical tool envelopes, capability gates, and artifact serialisation that a generic library does not provide; (d) the 8 algorithms in scope are small enough to implement and test directly. A future adapter could wrap Rubix ML behind the same `EstimatorInterface` if depth is needed.

---

## 7. Target architecture

### 7.1 Decision

**Adopt a three-part split:**

1. **Engine** — algorithms and math in `lib/core`, framework-agnostic, no WordPress calls.
2. **Adapters** — Pro-only data providers, model store, PII policy, scheduling.
3. **Surface** — a minimal generic tool set tagged `data_analytics`; domain tools call the engine directly.

### 7.2 Diagram

```mermaid
flowchart TD
    subgraph Engine["lib/core — framework-agnostic"]
        C[Contracts<br/>Estimator / Classifier / Regressor / Clusterer]
        M[Math<br/>Matrix · Distance · Stats · Random]
        P[Preprocessing<br/>Scale · Encode · Impute · Split]
        A[Algorithms<br/>8 estimators]
        E[Evaluation<br/>Metrics · CV · Reports]
        S[Serialization<br/>schema-versioned JSON]
    end

    subgraph Pro["addons/pro — WordPress adapters"]
        D[Training data providers<br/>Woo · CRM · Metrics · Eval]
        R[Model store<br/>versions · aliases · model cards]
        T[Generic tools<br/>ml_train · ml_predict · ml_evaluate · ml_list_models]
        H[Drift monitor + retrain schedule]
    end

    subgraph Gov["Existing harness / eval plane"]
        ES[Eval suite registry + run store]
        RD[Regression detector]
        AL[Artifact lifecycle<br/>shadow → admission → verification → deploy]
        RF[Reward functions + acceptance tracker]
    end

    A --> C
    M --> A
    P --> A
    E --> C
    S --> C
    D --> T
    R --> T
    T --> C
    E --> T
    R --> ES
    ES --> RD
    RD --> AL
    RF --> D
    A --> H
```

### 7.3 Proposed layout

```
lib/core/src/
  Application/Ml/
    EstimatorInterface.php
    ClassifierInterface.php
    RegressorInterface.php
    ClustererInterface.php
    Pipeline.php
  Domain/Ml/
    ValueObject/
      TrainingSet.php
      Prediction.php
      ModelArtifact.php
      EvaluationReport.php
    Service/
      Preprocessor.php
      TrainTestSplitter.php
      CrossValidator.php
      Metrics.php
  Infrastructure/Ml/
    Algorithm/
      LinearRegression.php
      LogisticRegression.php
      DecisionTree.php
      RandomForest.php
      KNearestNeighbors.php
      SupportVectorMachine.php
      KMeans.php
      NaiveBayes.php
    Math/
      Matrix.php
      Distance.php
      Stats.php
      SeededRandom.php
    Serializer/
      JsonModelSerializer.php
```

```
addons/pro/includes/ml/
  class-wp-mcp-ai-ml-service.php
  class-wp-mcp-ai-ml-model-store.php
  class-wp-mcp-ai-ml-training-data-provider.php
  class-wp-mcp-ai-ml-eval-suite.php
  class-wp-mcp-ai-ml-drift-monitor.php
```

```
lib/wordpress-adapter/src/Adapter/
  MlModelStore.php          // CPT or custom table; implements ModelStoreInterface
  MlTrainingData.php        // read-only feature/label queries; implements TrainingDataProviderInterface
  MlMetricSink.php          // optional: predictions/metrics into the existing metric store
```

**Note:** `lib/core` uses `Application/`, `Domain/`, and `Infrastructure/` today. The subfolder names above should be aligned with the existing conventions in those directories during Phase 0; the important part is the contract boundary, not the folder spelling.

### 7.4 Contracts (shape only)

```php
interface EstimatorInterface {
    public function fit( array $samples, array $labels = array() ): self;
    public function predict( array $samples ): array;
    public function score( array $samples, array $labels ): float;
    public function get_params(): array;
    public function set_params( array $params ): self;
    public function is_fitted(): bool;
}
```

Design rules:

- **Pure PHP, no WordPress functions** inside `lib/core`.
- **Seeded randomness** injected, never `rand()`/`mt_rand()` directly.
- **Log-space** probability paths (naive Bayes, logistic loss) to avoid underflow.
- **Schema-versioned JSON** serialisation; never `unserialize()` model payloads.
- **Fit transforms on train only**; the pipeline stores learned means/ranges/categories.
- **Bounded loops** with explicit iteration limits and convergence tolerances.

### 7.5 Where each algorithm lives and what it replaces

| Algorithm | Engine class | First consumer |
|---|---|---|
| Linear regression | `LinearRegression` (OLS + optional ridge) | `revenue_forecast`, `forecast_pipeline_revenue`, `inventory_forecast` |
| Logistic regression | `LogisticRegression` | Churn, lead scoring, case outcome, CRE credit risk, learned tool scorer |
| Decision tree | `DecisionTree` | Explainable churn/lead rules; fallback where forests are too large |
| Random forest | `RandomForest` | CRM lead scoring, churn, inventory demand drivers |
| KNN | `KNearestNeighbors` | Similar-customer/product lookups, cold-start recommendations |
| SVM | `SupportVectorMachine` | Small, high-dimensional text/classification tasks |
| K-means | `KMeans` (k-means++ + restarts + silhouette) | `customer_segmentation_ml` |
| Naive Bayes | `NaiveBayes` (Gaussian + multinomial) | Message intent, email hygiene, lightweight text classification |

### 7.6 What NOT to do

- **Do not put algorithms in `orchestration`.** Orchestration owns *when/who executes*; ML owns *what is computed*. An ML engine there would force every domain toolkit to depend on the schedule manager and autonomous-session runtime.
- **Do not create a 13th top-level toolkit.** The `data_analytics` category already exists. A new folder would duplicate the `analytics` Pro bundle and its `enable_analytics_toolkit` gate.
- **Do not add a Python runtime dependency.** It breaks shared-hosting installability and the plugin's single-runtime contract. If scale demands it, add an optional external-service adapter behind the same contract.
- **Do not build deep learning, AutoML, or a feature store in v1.** The 8 algorithms plus preprocessing, metrics, and persistence are the deliverable.

### 7.7 Where the ML tools should be registered

Two steps are required and both are easy to miss:

1. **File registration** — Pro tools are explicitly registered in `wp_mcp_ai_pro_register_tools()` (`addons/pro/mcp-ai-wpoos-pro.php:684`). Adding files to `addons/pro/includes/tools/analytics/` is not sufficient by itself.
2. **Toolkit tagging** — each new tool must declare `'toolkit' => 'data_analytics'` in `get_definition()` and be added to the DATA & ANALYTICS section of `includes/toolkit-metadata-mapping.php`.

**Finding:** the three existing ML-adjacent analytics tools do not declare a `toolkit` key in `get_definition()`, and none of their slugs appear in `toolkit-metadata-mapping.php`. If confirmed against the live registry, they will not surface through `get_toolkit_tools( 'data_analytics' )`. This should be fixed regardless of the engine decision.

### 7.8 Package and adapter impact

The engine is not a Pro-only change. It crosses the `nvoos/core` package boundary, so the work must be planned per layer.

| Layer | Change | Size | Notes |
|---|---|---|---|
| `lib/core` | New `Application/Ml`, `Domain/Ml`, `Domain/Contract` ports, `Infrastructure/Ml` algorithms, tests, PHPStan | **Large** | Additive only; no edits to `ChatOrchestrator`, `ProviderRouter`, or `ToolRegistry` |
| `lib/wordpress-adapter` | `MlModelStore`, `MlTrainingData`, optional `MlMetricSink` | **Small** | One adapter per file, one WP subsystem per adapter, thin wrappers, no business logic |
| `includes/bridge/` | **None** | None | This is the WP 7.0 Connectors bridge (credential resolver, flush, WP70), not the domain adapter layer |
| `lib/laravel-adapter` | Same ports, only if Laravel needs training/prediction | **Optional** | Bind in `ServiceProvider/NvoosServiceProvider.php`; mirror `Adapter/MediaWorkerMathEngine.php` |
| Pro addon | Tool wrappers, registration, settings, model-store UI, harness wiring | **Medium** | `addons/pro/includes/ml/` plus `wp_mcp_ai_pro_register_tools()` |
| Docs / CI | Folder READMEs, Domain/Application tables, `lib/core` tests and PHPStan | **Small** | `composer run docs:check-folder-readmes:lib`; level 8 must stay clean |

#### Constraint 1 — PHP 8.2 gate

`includes/bootstrap/oos-bridge.php:26-40` bails on PHP < 8.2 because `lib/core` DTOs use `readonly` classes. The plugin still supports PHP 8.1. Therefore:

- If the engine lives in `lib/core`, **ML features are 8.2+ only** and must degrade cleanly on 8.1 (tool `is_available()` returns false with a clear reason).
- If 8.1 support is mandatory for ML, the engine must live in the Pro addon instead — at the cost of framework-agnostic reuse and Laravel parity.

This is recorded as decision D8.

#### Constraint 2 — package weight and licence

`lib/core` is the published MIT package `nvoos/core` with zero runtime dependencies. `lib/wordpress-adapter` is GPL-3.0-or-later and depends on `nvoos/core`.

- Eight small estimators plus math/preprocessing/evaluation is acceptable package weight and stays MIT.
- Deep learning, a feature store, or a large AutoML surface would justify extracting a separate `nvoos/ml` package later.
- Algorithm code in `lib/core` must not call WordPress functions; all I/O goes through domain ports implemented by adapters.

#### Constraint 3 — contract precedent

`lib/core/src/Domain/Contract/MathEngineInterface.php` is the existing template: a domain-owned port, a typed `ERROR_UNAVAILABLE` constant, and runtime adapters that either implement it or report unavailability. ML ports should follow the same shape rather than inventing a second adapter convention.

---

## 8. Harness and eval integration

The harness already provides the **right** abstractions; they need to be pointed at numeric models.

### 8.1 Model quality as an eval suite

Register a suite via `wp_mcp_ai_register_eval_suites`:

| Eval case field | Value |
|---|---|
| Suite slug | `ml-model-quality` |
| Artifact type | `ml_model` |
| Case | A labelled holdout row |
| Pass criterion | Metric threshold (e.g. F1 ≥ baseline, RMSE ≤ baseline) |
| Summary | Map aggregate metrics to `pass_rate`, `error_rate`, `abstention_rate` |

This reuses `WP_MCP_AI_Eval_Run_Store` (history), `WP_MCP_AI_Eval_Regression_Detector` (drift against baseline), and the existing CLI/dashboard surfaces with no new storage.

### 8.2 Promotion through the artifact lifecycle

A trained model is an artifact. Promotion should follow the existing path:

```
train → shadow (compare against incumbent) → admission gate (structural, PII, marginal gain)
      → verification gate → deploy → learning log
```

This avoids a parallel "model deployment" system and gives model promotion the same audit trail as prompt/skill evolution.

### 8.3 First consumer: the learned tool scorer

This is the lowest-risk proof of the whole stack:

- **Hook:** `wp_mcp_ai_harness_tool_score` (already documented for this purpose).
- **Algorithm:** logistic regression (binary: accepted/successful vs. not).
- **Features:** capability flags, task class, historical acceptance rate, risk level, latency bucket, context length.
- **Labels:** `WP_MCP_AI_Tool_Chain_Acceptance_Tracker` + eval-suite outcomes.
- **Guardrail:** keep the heuristic as the fallback; ship behind a flag; require the admission gate's marginal-gain check before enabling.

If this pilot cannot beat the heuristic on held-out data, that is itself a valuable result and a reason to stop before expanding.

### 8.4 Reward and Goodhart guard

The `WP_MCP_AI_Reward_Function_Registry` already enforces a counter-metric for every reward. Apply the same discipline to model objectives:

| Model | Primary metric | Counter-metric |
|---|---|---|
| Churn | Recall at fixed precision | Revenue-at-risk captured; false-positive outreach cost |
| Segmentation | Silhouette | Segment stability across seeds/windows; minimum segment size |
| Revenue forecast | RMSE / MAPE | Bias (mean signed error); interval coverage |
| Lead scoring | PR-AUC | Downstream conversion lift, not just score separation |

### 8.5 Drift

Use `WP_MCP_AI_Metric_Event_Store` to persist, per model version:

- input schema/null-rate checks;
- prediction distribution (mean, quantiles, positive rate);
- realised performance once labels arrive;
- feature drift summaries.

Monitor in that order; it is the cheapest-to-most-expensive sequence and matches practitioner guidance.

---

## 9. Phased roadmap

Effort is indicative for one engineer familiar with the codebase.

### Phase 0 — Foundation (1–2 weeks)

- `EstimatorInterface` and mixin-style defaults.
- `Math\{Matrix, Distance, Stats, SeededRandom}`.
- `Preprocessor` (standardise, min-max, one-hot, impute) and `TrainTestSplitter` (random + temporal).
- `Metrics` (regression, classification, clustering).
- Golden-fixture test harness.

**Exit criteria:** metrics and preprocessing match reference values; seeded RNG is deterministic across runs.

### Phase 1 — Five core estimators (2–3 weeks)

- `LinearRegression` (multivariate, optional ridge).
- `LogisticRegression` (IRLS or gradient descent, L2, class weights).
- `KNearestNeighbors`.
- `KMeans` (k-means++, multiple restarts, inertia, silhouette).
- `NaiveBayes` (Gaussian + multinomial).

**Exit criteria:** each estimator passes synthetic-data tests; K-means recovers known clusters; logistic matches a reference fixture; no estimator uses unseeded randomness.

### Phase 2 — Trees, forest, SVM (2–3 weeks)

- `DecisionTree` (CART, Gini/entropy, depth/leaf limits).
- `RandomForest` (bagging, feature subsampling, OOB).
- `SupportVectorMachine` (linear + RBF; one-vs-rest for multiclass).

**Exit criteria:** tree/forest match reference splits on toy data; SVM converges on separable data; serialised forest size is bounded and documented.

### Phase 3 — Persistence and surface (1–2 weeks)

- JSON serializer with schema version.
- Model store with versions and aliases (`candidate`, `champion`).
- `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models`.
- Registration in `wp_mcp_ai_pro_register_tools()`.
- `toolkit => data_analytics` and mapping entries.
- Capability gates and canonical envelopes.

**Exit criteria:** train → save → load → predict round-trip; tool tests; toolkit discovery shows the tools; the `lib/wordpress-adapter` ports are implemented and the adapter README table is updated.

### Phase 4 — Evaluation and explainability (1–2 weeks)

- k-fold and stratified CV.
- Confusion matrix, ROC-AUC, PR-AUC, calibration.
- Coefficients, tree importance, permutation importance.
- Per-prediction contributor output for the top features.

**Exit criteria:** every model report includes the standard metrics; explain output is available for linear, tree, and forest models.

### Phase 5 — Governance and operations (2 weeks)

- Model card generation (intended use, factors, metrics, caveats, PII).
- Eval suite `ml-model-quality`.
- Drift monitor and retraining schedule.
- Promotion through the artifact lifecycle.
- Learned tool-scorer pilot.

**Exit criteria:** a model can be trained, evaluated, shadowed, admitted, deployed, monitored, and rolled back using existing harness primitives.

### Interim hardening (can ship before Phase 0)

These are stopgaps, not substitutes for the engine:

1. Guard `n < 3` in `forecast_linear_regression()`.
2. Use centred `Sxx` in the prediction-interval denominator.
3. Add inertia and silhouette to the existing K-means tool.
4. Rename the churn output to `risk_score` and document it as a scorecard, not a probability.
5. Fix toolkit tagging for the three analytics tools.

---

## 10. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Pure-PHP performance on large datasets | High | Medium | Row/feature ceilings; chunked prediction; document limits; optional external adapter |
| Numeric instability (underflow, singular matrices) | Medium | High | Log-space probabilities; pivoted Gaussian elimination; convergence checks; fixtures |
| Data leakage in temporal forecasts | High | High | Temporal splitter as the default for time series; fit transforms on train only |
| Model serialisation vulnerabilities | Low | High | JSON only; schema validation; no `unserialize()`; capability-gated writes |
| PII in training data | Medium | High | Reuse PII filter; aggregate features; consent/provenance fields in model card |
| Goodharting on a single metric | Medium | Medium | Reward-registry-style counter-metrics; holdout evaluation |
| Scope creep into deep learning/AutoML | Medium | Medium | Explicit non-goals in this proposal; 8-algorithm scope |
| Duplicate model stores (harness vs. ML) | Low | Medium | Reuse artifact lifecycle; one `ml_model` artifact type |
| Toolkit surface bloat | Medium | Low | Cap at 4 generic tools; domain tools call the engine |

---

## 11. Test strategy

| Level | What | Examples |
|---|---|---|
| Unit | Math, metrics, preprocessing | Matrix inverse against known values; RMSE, F1, silhouette; scaler fit/transform |
| Estimator | Each algorithm on synthetic data | K-means recovers 3 Gaussian blobs; logistic separates two moons; NB returns valid probabilities |
| Golden fixtures | Precomputed reference outputs | Store JSON fixtures generated offline; assert within tolerance |
| Property | Invariants | Probabilities sum to 1; K-means inertia non-increasing; scaled data has zero mean/unit variance |
| Integration | Train → save → load → predict → evaluate | WooCommerce fixture orders → churn model → eval suite |
| Performance | Ceilings | 1k and 10k rows; assert time and memory budgets |
| Security | Capability and input handling | `manage_options` on train/promote; sanitised arrays; no object injection |

Test conventions should follow the existing Docker PHPUnit setup described in `.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md`.

---

## 12. Decisions needed

| # | Decision | Recommendation |
|---|---|---|
| D1 | Engine vs. Rubix ML dependency | First-party engine; adapter seam for Rubix ML later |
| D2 | Model storage | CPT `wp_mcp_ai_ml_model` for payload + meta (version, algorithm, params, metrics, seed), with a documented 256 KB ceiling; move to a custom table if exceeded |
| D3 | Tool surface size | Four tools: `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models`; explain folded into evaluate |
| D4 | Promotion mechanism | Reuse harness artifact lifecycle; do not add a parallel deploy system |
| D5 | First consumer | Learned tool scorer behind `wp_mcp_ai_harness_tool_score`, feature-flagged |
| D6 | Multiclass SVM | One-vs-rest for v1 |
| D7 | Calibration | Platt scaling for logistic/SVM in Phase 4; not v1 |
| D8 | PHP 8.1 support for ML | Gate ML to PHP 8.2+ and degrade cleanly on 8.1; do not move the engine to Pro solely for 8.1 |
| D9 | Package boundary | Keep the 8 algorithms in `lib/core` (MIT, zero deps); extract `nvoos/ml` only if scope grows beyond classical ML |

---

## 13. Enhancement map by existing product surface

This is where the 8 algorithms create visible product value, beyond the engine itself.

| Surface | Current | Enhancement |
|---|---|---|
| **Analytics toolkit** | Heuristic churn; random-init K-means; univariate OLS | Logistic churn with calibrated probabilities; K-means++ with silhouette; ridge/seasonal regression with R² and interval coverage |
| **E-commerce** | Deterministic inventory forecast; CLV formula | Demand regression with seasonality; quantile safety stock; CLV regression with drivers |
| **CRM** | Rule-based ICP scoring; weighted pipeline | Logistic lead scoring; random-forest feature importance; calibrated conversion probabilities |
| **Law firm** | Case outcome predictor (domain scoring) | Logistic regression with calibration and explainability, clearly labelled as decision support |
| **CRE / finance** | Credit and environmental risk scorers | Logistic scorecards with validated coefficients and holdout metrics |
| **Healthcare** | Appointment/no-show style workflows | Logistic no-show risk with privacy-safe aggregate features |
| **Food & beverage** | Report builder | Seasonal demand regression with weekday/holiday features |
| **Harness** | Heuristic tool scoring with 0.3/0.4/0.3 blend | Learned logistic scorer trained on eval/acceptance outcomes |
| **Content search** | TF-IDF/BM25 | Naive Bayes or logistic text classification for intent/topic routing |

---

## Appendix A — Evidence index

| Claim | File |
|---|---|
| `Nvoos\Core\` PSR-4 root | `lib/core/composer.json:30` |
| 12 functional toolkits, `data_analytics` | `includes/class-wp-mcp-ai-toolkit-registry.php:97` |
| Toolkit constant | `includes/domain/class-wp-mcp-ai-toolkit-constants.php:52` |
| Toolkit discovery reads `get_definition()['toolkit']` | `includes/class-wp-mcp-ai-toolkit-registry.php:266-300` |
| Toolkit slug mapping | `includes/toolkit-metadata-mapping.php:271-303` |
| Analytics toolkit gate | `addons/pro/includes/tools/analytics/init.php:22` |
| Pro tool registration | `addons/pro/mcp-ai-wpoos-pro.php:684` |
| K-means implementation | `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-customer-segmentation-ml.php:338-460` |
| Churn scorecard | `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-churn-prediction.php:344-410` |
| OLS forecast | `addons/pro/includes/tools/analytics/class-wp-mcp-ai-tool-revenue-forecast.php:397-448` |
| Inventory forecast formula | `addons/pro/includes/tools/ecommerce/class-wp-mcp-ai-tool-inventory-forecast.php:410-527` |
| Tool chain confidence blend | `includes/services/class-wp-mcp-ai-tool-chain-predictor.php:148-173` |
| Learned-scorer seam | `includes/harness/class-wp-mcp-ai-tool-router-harness.php:12` |
| Eval run store | `includes/measurement/eval/class-wp-mcp-ai-eval-run-store.php` |
| Regression detector | `includes/measurement/eval/class-wp-mcp-ai-eval-regression-detector.php` |
| Reward function anti-gaming rule | `includes/measurement/class-wp-mcp-ai-reward-function-registry.php:6-13` |
| Metric event table | `includes/measurement/class-wp-mcp-ai-metric-event-store.php:118-136` |
| Artifact admission gate | `includes/harness/class-wp-mcp-ai-artifact-admission-gate.php` |
| Pro module registry | `addons/pro/includes/class-wp-mcp-ai-pro-module-registry.php` |
| PHP 8.2 gate for `lib/core` | `includes/bootstrap/oos-bridge.php:26-40` |
| PHPStan level 8 for `lib/core` | `lib/core/phpstan.neon.dist:6` |
| Adapter conventions | `lib/wordpress-adapter/README.md` (one adapter per file, thin wrappers) |
| Domain-port precedent | `lib/core/src/Domain/Contract/MathEngineInterface.php` |
| Laravel binding precedent | `lib/laravel-adapter/src/ServiceProvider/NvoosServiceProvider.php`; `Adapter/MediaWorkerMathEngine.php` |

## Appendix B — Reproduction commands

```bash
# Confirm the only algorithm implementations currently present
grep -rn --include=*.php -i "kmeans\|k-means\|logistic\|random forest\|support vector\|naive bayes\|decision tree\|k-nearest" \
  includes lib/core/src addons/pro/includes | grep -v vendor

# Inspect the analytics tool surface
ls addons/pro/includes/tools/analytics

# Confirm toolkit metadata for the ML-adjacent tools
grep -n "'toolkit'" addons/pro/includes/tools/analytics/*.php
grep -n "customer_segmentation\|churn_prediction\|revenue_forecast" includes/toolkit-metadata-mapping.php

# Inspect the learned-scorer seam
sed -n '1,40p' includes/harness/class-wp-mcp-ai-tool-router-harness.php

# Inspect evaluation and governance primitives
ls includes/measurement/eval includes/harness
```

---

## Appendix C — Out of scope

- Deep learning or neural networks.
- GPU or external inference infrastructure.
- AutoML / hyperparameter search UI.
- A feature store.
- Collaborative filtering / recommender systems (adjacent, but a separate proposal).
- Time-series models beyond regression with seasonal features (ARIMA/Prophet-class models are a separate decision).

---

## Addendum — Runtime profile decisions (2026-12-02)

The implementation plan was expanded after the first merge. Two decisions in this proposal are refined:

### D10 — One engine, two runtime profiles (supersedes the "Laravel optional" note in §7.8)

`lib/core` remains the single implementation of the algorithms, preprocessing, metrics, serialization, and the new `MlService`. WordPress and Laravel are **operational profiles**:

- **WordPress:** CPT model store, Action Scheduler/DB queue, object cache, `manage_options`, Pro providers.
- **Laravel:** Eloquent `ml_models`/`ml_model_aliases`/`ml_model_events`, native queue jobs (`TrainModelJob`, `EvaluateModelJob`, `BatchPredictJob`, `RetrainModelJob`), `Schedule::job()`, `Cache::remember`, policies, tenant scope.

Laravel is not a fork and does not get a second estimator implementation. It is the operational reference profile because its queue, scheduler, cache, and policy primitives match the workload better than WordPress's.

### D11 — Model payload ceiling

The CPT is suitable up to 256 KB. Payloads between 256 KB and 8 MB spill to `wp_mcp_ai_ml_payloads`; above 8 MB the train call is refused with `ml_model_too_large`. This removes the implicit random-forest ceiling recorded as open question 1.

### Service topology (summary)

The plan now specifies four load tiers: inline prediction (T0), queue (T1), dedicated RabbitMQ/Laravel worker (T2), and optional external inference (T3). It records what each available service is actually for:

- **RabbitMQ:** T2 distribution, priorities, DLQ; requires a live worker and a versioned message contract.
- **Redis/Memcached:** cache and locks, not a job store.
- **Action Scheduler / DB queue:** T1 and scheduling on WordPress.
- **Laravel queue + Horizon:** the reference T1/T2 profile.
- **Velocity:** Node/static only; suitable for a dashboard or optional sidecar, not PHP training.
- **media-worker:** media work, not tabular ML.
- **Hermes:** not present in this repository; only Hermes LLM model IDs exist. Treat an external Hermes agent as an MCP client, not an integration.

The RabbitMQ schema/route mismatch identified during review is fixed: the client and worker now share a canonical v1 message, both key pairs are accepted, class-name handlers dead-letter, duplicate jobs are skipped via the job store, the heartbeat gates the Action Scheduler fallback, and the `wp_mcp_ai.ml` exchange carries `ml.train|evaluate|predict|retrain` queues.

See the implementation plan §22–§33 for the normative detail, file manifests, acceptance tests, and revised estimates.
