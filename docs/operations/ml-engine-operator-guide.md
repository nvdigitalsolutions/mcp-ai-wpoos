# Classical ML Engine — Operator Guide

Proposal 176. This guide covers enabling, training, evaluating, promoting, and
rolling back classical ML models, plus the calibration, explainability, drift,
and SLO surfaces added by the engine.

The engine is optional and additive. Every existing deterministic analytics
path keeps working when the engine is unavailable.

## Requirements

| Requirement | Detail |
|---|---|
| PHP | 8.2 or newer for the engine. The plugin itself still runs on PHP 8.1; the ML tools report themselves unavailable there. |
| Build | The complete build with `lib/core` present (`Nvoos\Core\Infrastructure\Ml\EstimatorFactory` must be loadable). |
| Setting | `enable_advanced_analytics_toolkit` (or `enable_analytics_toolkit`) in `wp_mcp_ai_settings`. |
| Capability | All five ML tools require `manage_options`. |

### Master switch

The `wp_mcp_ai_ml_enabled` filter is applied in both the Pro service and the
tool availability checks. Returning false hides the tools, blocks the service,
and leaves stored models untouched:

```php
add_filter( 'wp_mcp_ai_ml_enabled', '__return_false' );
```

This is the fastest rollout rollback: no data migration is required and the
deterministic analytics tools are unaffected.

## Storage profiles

| Profile | Model artifacts | Aliases | Payload spill |
|---|---|---|---|
| WordPress | Private `wp_mcp_ai_ml_model` CPT plus post meta | `wp_mcp_ai_ml_model_aliases` option | `{prefix}wp_mcp_ai_ml_payloads` table |
| Laravel | `nvoos_ml_models` table | `nvoos_ml_aliases` table | Stored inline in the model row |

Payloads larger than 256 KB spill out of post meta; payloads over 8 MB are
rejected with `ml_model_too_large`. The JSON serializer is versioned and
verifies a content hash on load, so a tampered or truncated artifact fails
closed with `ModelSchemaException`.

The artifact schema is now **v3**. v3 adds `dataset_contract` and
`evaluation_evidence`; v1 and v2 artifacts still hydrate, with both fields
`null`, and re-serialise without loss.

In Laravel, models are tenant-scoped through `EloquentMlModelStore`, the
`nvoos_ml_models`/`nvoos_ml_aliases` migrations, and `TrainMlModelJob`; the
`MlModelPolicy` gates access. The Artisan commands are the operational surface:

```bash
php artisan nvoos:ml:train --help
php artisan nvoos:ml:list
php artisan nvoos:ml:promote {id} {alias}
php artisan nvoos:ml:evaluate {id}
```

## Tool surface

| Tool | Purpose | Key arguments |
|---|---|---|
| `ml_train` | Train and store an artifact | `algorithm`, `rows` or `source`, `label_key`, `feature_keys`, `params`, `seed`, `async`, `priority`, `idempotency_key`, `dataset_contract`, `degradation` |
| `ml_predict` | Score rows with a stored model | `model_id` (id or alias), `rows`, `explain` |
| `ml_evaluate` | Evaluate against labelled rows | `model_id`, `rows`, `label_key` |
| `ml_list_models` | List stored artifacts | `algorithm`, `limit` |
| `ml_job_status` | Poll an async training job | `job_id` |

Algorithms: `linear_regression`, `logistic_regression`, `decision_tree`,
`random_forest`, `k_nearest_neighbors`, `support_vector_machine`, `k_means`,
`naive_bayes`.

### Training-data sources

`ml_train` accepts inline `rows` or a read-only provider in `source`:

| Source | Contents |
|---|---|
| `rows` (default) | Caller-supplied row maps |
| `woocommerce_orders` | Order-line facts |
| `woocommerce_products` | Product/catalogue facts |
| `inventory` | Stock and movement facts |
| `metric_events` | Metric event history |
| `crm_deals` | Closed CRM deals joined to their source lead (win/loss label) |

Providers cap reads with `source_limit` (default 2,000, maximum 5,000). The CRM
provider resolves the lead through `_lead_id`, `lead_id`, or `_deal_lead_id`
(deal creation paths differ) and only emits closed deals, so open pipeline
never becomes supervised data.

### Limits

`MlBudget` caps every training request: 100,000 rows, 200 features, 100 trees,
depth 12, 600 seconds, and a 1 MB serialized payload. Requests over the rows or
features caps fail with `wp_mcp_ai_ml_budget_exceeded`; over-size payloads fail
with `ml_model_too_large`. These are constants, not settings, so a caller
cannot raise them at runtime.

### Asynchronous training

`ml_train` with `async: true` enqueues `nvoos.ml.train` and returns a `job_id`.
Poll it with `ml_job_status`. `priority` accepts `low`, `normal`, or `high`;
`idempotency_key` de-duplicates repeated submissions.

The RabbitMQ path routes `ml.train` to the `.ml.training` queue (6-hour TTL,
dead-letter to `wp_mcp_ai.deadletter`). Run `bin/ml-worker.php` as a dedicated
consumer so a long fit cannot head-of-line block interactive tools. See
[RabbitMQ ML consumer](rabbitmq-ml-consumer.md) for the systemd unit and DLQ
replay procedure.

Without a queue client, async requests fail with a typed error; keep `async`
false on single-server installs that have not deployed a worker.

## Dataset contracts

A **dataset contract** declares the population a model may be trained on, so a
later evidence record can prove which rows produced which metrics. Supply it as
the `dataset_contract` argument to `ml_train`:

```json
{
  "id": "orders-churn-v1",
  "version": 1,
  "declared_rows": 4200,
  "population": {
    "required_fields": ["order_id", "total", "status", "created_at"],
    "features": ["total", "status"],
    "target": "churned",
    "label_source": "execution",
    "label_time_key": "churned_at",
    "entity_key": "customer_id",
    "min_rows": 500
  }
}
```

Training is rejected before any artifact is saved when the rows violate the
contract. The error is `wp_mcp_ai_ml_training_failed` and the message lists the
errors:

| Error | Meaning |
|---|---|
| `declared_rows_missing` | The contract does not declare a row count |
| `row_count_mismatch` | Declared count differs from the admitted rows |
| `below_min_rows` | Fewer rows than `min_rows` |
| `missing_field` / `null_field` | A required field is absent or null (aggregated per field, with up to five example row indices) |
| `target_in_features` | The target is listed in `features` |
| `label_source_missing` / `label_time_key_missing` | A target is set without label provenance |
| `content_hash_mismatch` | The stored contract hash does not match the rows supplied |

Rules worth knowing:

- `declared_rows` must equal the row count exactly. It is how a silently
truncated provider is caught.
- `label_source` must be `execution`, `human`, or `import`. `label_time_key`
falls back to the population's `time_key` when the label time is not stated
separately.
- The contract is hashed **together with the rows**. The hash is stored on the
artifact as `dataset_contract.content_hash` and is what evidence verifies.
- Population keys are allowlisted by the tool; unknown keys are dropped rather
than stored.

### Evidence

Training records **frozen evidence** in the eval run summary: the artifact
content hash, dataset hash, contract hash, metric version, runtime, baseline
metrics and degradation verdict. Freezing is one-way, so a promotion decision
can cite a record that cannot change afterwards.

A model trained under a contract is not admitted without matching evidence.
`admit()` and `verify()` report `evidence_status` — `verified`,
`missing_evidence`, `evidence_mismatch`, `bypassed_rollback`, or
`not_required` — plus the specific hash errors in `evidence_errors`.
Artifacts without a contract keep the pre-contract path. To require evidence for
every artifact, enable the `wp_mcp_ai_ml_require_evidence` filter.

### Metric baseline (caller-supplied comparison)

The `metric_baseline` argument compares the new run with reference metrics you
supply:

```json
{
  "baseline": { "accuracy": 0.94 },
  "tolerance": { "accuracy": 0.01 },
  "direction": { "accuracy": "higher" }
}
```

Each delta is an **adverse** change: positive means the model got worse.
Direction defaults to "lower is better" for loss/error-shaped metric names and
"higher is better" otherwise; `direction` overrides it. Tolerance is opt-in per
metric — without one, a metric still contributes a delta and can be the worst
mover, but it cannot mark the run `breached`. The verdict appears in the
evaluation report as `metric_comparison`, which carries `deltas`, `worst`,
`worst_delta` and `breached`, and is distinct from the simple-model baseline
below.

> **Renamed in 3.5.0.** This object used to be called `degradation`. It is now
> `metric_baseline`, and `degradation` is the robustness suite mode. Callers
> still sending the old object to `degradation` receive
> `TrainingRequest degradation mode is not supported` rather than a silent
> reinterpretation.

### Degradation suite

`degradation: "standard"` re-fits and re-scores the candidate under seven seeded
conditions and reports how far each one moves the primary metric:

```text
clean            no change (the reference point)
mcar_10          10% of feature cells set to null
mcar_25          25% of feature cells set to null
gaussian_0.05    Gaussian noise at 0.05 × each feature's SD
gaussian_0.10    Gaussian noise at 0.10 × each feature's SD
train_fraction_0.5    train on 50% of the training split
train_fraction_0.25   train on 25% of the training split
```

Rules that matter operationally:

- The target column is never corrupted. Missingness and noise apply to features
  only, so a degraded score measures input loss rather than label loss.
- Noise scales by each feature's own standard deviation, and a constant feature
  receives none.
- Training-fraction reduction is stratified for classifiers, so a 25% subset of
  an imbalanced set still contains every class.
- The run is deterministic: the same seed and rows produce identical metrics.
  The seed defaults to 42 when the request does not set one.
- Each condition is isolated. A condition that cannot be scored records
  `error: evaluation_failed` and the suite continues; it does not abort the
  run or contribute a fabricated zero.
- `max_rows` caps the rows each condition sees (default 5,000). The clean
  holdout metrics still come from the full run.
- `none` (the default) skips the suite entirely and stores `degradation: []`.

Output shape:

```json
{
  "conditions_run": ["clean", "mcar_10", "mcar_25", "..."],
  "conditions": { "clean": { "metrics": {}, "retained_fraction": 1.0, "samples": 0, "train_rows": 0, "error": null } },
  "metrics_by_condition": { "clean": { "r2": 0.91 } },
  "delta_vs_clean": { "mcar_25": { "r2": 0.12 } },
  "worst_case": "mcar_25",
  "worst_delta": 0.12,
  "primary_metric": "r2",
  "seed": 42
}
```

`delta_vs_clean` is adverse (positive = worse) and uses the same direction rule
as the metric baseline and the promotion gate.

### Simple-model baseline

Every supervised run that has a holdout also fits a deliberately simple
reference model on the **same** training split and scores it on the **same**
holdout: logistic regression for classification, linear regression for
regression. This answers "did the candidate beat the simplest model that uses
these features?", which the trivial majority/mean baseline cannot.

The result is stored in the evaluation report as `model_baseline` and on the
model card as `evaluation_data.model_baseline`:

```json
{
  "algorithm": "logistic_regression",
  "baseline_metrics": { "accuracy": 0.84 },
  "candidate_delta": { "accuracy": 0.06 },
  "primary_metric": "accuracy",
  "gain": 0.06,
  "error": null
}
```

A positive `gain` means the candidate is better. A baseline that cannot be
fitted records `error: baseline_failed` and `gain: null`; it never reports zero.

### Runtime and optional promotion gates

Every run records wall-clock timings: `timings.fit_ms`, `timings.evaluate_ms`
and `timings.total_ms` in the evaluation report. `runtime_ms` on the report and
the model card is the same integer, and the run summary carries it when frozen
evidence is recorded. It measures the ML work (fit, scoring, baseline, optional
suite) and deliberately excludes artefact serialisation and storage, so
infrastructure noise cannot decide a promotion.

The promotion gate's two policy checks are **off by default**:

| Filter | Default | Failure reasons |
|---|---|---|
| `wp_mcp_ai_ml_require_baseline_gain` | `false` | `below_baseline` (gain ≤ 0), `baseline_unavailable` (no baseline recorded) |
| `wp_mcp_ai_ml_max_runtime_ms` | `0` (disabled) | `runtime_exceeded`, `runtime_unavailable` (no runtime recorded) |

The admission report exposes `baseline_gain`, `baseline_gain_status`,
`runtime_ms`, `runtime_status` and `max_runtime_ms`. Statuses are
`not_required`, `verified`, `below_baseline` / `exceeded`, or
`unavailable`. An enabled-but-unverifiable check fails rather than passing:
if you ask for a budget, a model with no measurement has not met it.

The **NV oOS → Pro Dashboard → ML Models** screen reads the model card and
shows *Baseline gain*, *Worst case* and *Runtime* for each model, so the
signals the gate will use are visible before anyone attempts a promotion. A
missing measurement is omitted; a measured `0 ms` is shown, because the two
mean opposite things to the runtime gate.

### Run summary fields

`record_model_run()` writes these keys besides the detector inputs:

| Key | Source |
|---|---|
| `baseline_metrics` | evidence baseline (trivial baseline) |
| `degradation_worst` | suite `worst_case`, `null` when the suite did not run |
| `degradation_delta` | suite `worst_delta`, `null` when the suite did not run |
| `runtime_ms` | evidence runtime, `0` for runs recorded without evidence |
| `contract_hash`, `dataset_hash`, `metric_version` | provenance |
| `evidence` | the frozen record itself |

## Evaluation, calibration, and explainability

`ml_evaluate` returns the v2 evaluation report:

- Regression: `r2`, `rmse`, `mae`, `mape` plus prediction intervals.
- Classification: accuracy/precision/recall/F1, confusion matrix, ROC AUC,
  log loss, Brier score, and 95% confidence intervals.
- Calibration: reliability bins and the chosen calibrator (Platt or isotonic)
  when calibration is fitted. Calibration is stored on the artifact and applied
  automatically by `ml_predict`.
- Explainability: native coefficients/importances where the algorithm supports
  them, permutation importance otherwise. Pass `explain: true` to `ml_predict`
  for a per-request explanation.

Model cards are generated at training time. Identity-bearing feature names are
redacted: declared protected features plus a heuristic match for common PII
columns (`email`, `phone`, `name`, `address`, `zip`, `ssn`, `dob`, `iban`,
`card`, and similar). Redacted features are removed from `factors.features`,
counted in `factors.redacted_features`, listed in `piiFlags`, and flagged with
the `pii_features_redacted` caveat. The model still trains on them; only the
card is redacted.

## Promotion and rollback

The recommended lifecycle:

1. **Train** a candidate; note the returned model id.
2. **Evaluate** it on a labelled holdout and compare with the incumbent.
3. **Admit** it only when it passes structural, PII, evidence, and
   marginal-gain checks.
4. **Verify** it against the frozen evidence and the eval run history
   (regression detector).
5. **Promote** the alias (`champion`, `candidate`, or `tool-scorer`) through
   the promotion gate; the gate calls the model store only after both checks
   pass:

```php
$result = WP_MCP_AI_ML_Promotion_Gate::promote(
	$model_id,
	'champion',
	array(
		'metric'   => 'accuracy', // default: accuracy, r2, or silhouette
		'min_gain' => 0.0,
		'actor_id' => get_current_user_id(),
	)
);
```

The gate writes `wp_mcp_ai_ml_admitted_aliases` (alias → admitted model id) and
appends a learning-log entry to `wp_mcp_ai_ml_promotion_log` with the metric,
marginal gain, seed, row count, verification reason, and approver. Cron or CLI
callers pass `'system' => true` instead of an `actor_id`.

A direct store `promote()` still works, but it bypasses the admitted map; use
`WP_MCP_AI_ML_Promotion_Gate::rollback()` instead so the alias stays admitted.

6. **Verify** by predicting with the alias and checking `model.version`.

Rollback uses the gate's rollback mode:

```php
$result = WP_MCP_AI_ML_Promotion_Gate::rollback(
	'champion',
	$previous_model_id,
	array( 'actor_id' => get_current_user_id() )
);
```

It re-runs structural and PII admission (a rollback must still be a valid,
redacted model), skips the marginal-gain and eval-history gates (the previous
model is expected to score lower than the one being replaced), updates the
admitted-alias map so a rolled-back tool scorer stays active, and logs the
reason as `rollback`. Artifacts are immutable, so no retraining is required.
The alias map is visible in the read-only **NV oOS → ML Models** screen
(`nvoos-ml-models`) and through `ml_list_models`.

The harness bridge promotes a successful tool-scorer training run through the
gate (metric `accuracy`, minimum gain configurable with
`wp_mcp_ai_ml_tool_scorer_min_gain`). It is inert unless
`wp_mcp_ai_ml_tool_scorer_enabled` is true (or `enable_ml_tool_scorer` is set),
the alias exists, and the alias is in the admitted map; every failure path
returns the heuristic score unchanged and the model can move a score by at most
±25%.

## Automatic outcome training

`WP_MCP_AI_ML_Outcome_Trainer` closes the loop without manual labelling. It is
disabled by default; enable it with the `enable_ml_outcome_training` setting or
the `wp_mcp_ai_ml_outcome_training_enabled` filter.

When enabled, a weekly cron (`wp_mcp_ai_ml_outcome_training_tick`) runs:

1. Read the tool-chain acceptance history
   (`WP_MCP_AI_Tool_Chain_Acceptance_Tracker::METRIC_KEY`).
2. Build one row per predicted tool using the bridge feature set; the label is
   `accepted = 1` when the tool appears in the executed chain, and the entry's
   historical acceptance rate replaces the aggregate feature.
3. Refuse to train below `wp_mcp_ai_ml_outcome_training_min_rows` (default 50)
   and report `insufficient_data`.
4. Train through `WP_MCP_AI_ML_Harness_Bridge::train_scorer()`, which promotes
   only through the promotion gate.

The last report is stored in `wp_mcp_ai_ml_outcome_training_last`, and a
successful cycle fires `wp_mcp_ai_ml_outcome_training_completed`. Eval outcomes
feed the verification gate; they are not per-tool labels.

## Drift monitoring

`WP_MCP_AI_ML_Service::drift_check( $model_id, $reference_rows, $current_rows, $bins )`
compares a current window against training-time rows. The detector is selected
per site:

| `ml_drift_detector` | Behaviour |
|---|---|
| `psi` (default) | Population stability index — three-band status |
| `kswin` | Windowed two-sample Kolmogorov–Smirnov test |
| `ensemble` | Both, requiring agreement or a signal sustained across two consecutive checks |

`wp_mcp_ai_ml_drift_detector` overrides the setting per call. An unknown value
falls back to PSI, so a typo cannot disable the check.

### PSI bands

- `stable` — no feature crosses the moderate band (PSI < 0.1).
- `moderate` — at least one feature in the moderate band (0.1–0.25).
- `significant` — at least one feature in the significant band (≥ 0.25).

### KSWIN

The statistic is the two-sample KS distance per numeric feature; the threshold
is the asymptotic critical value `c(α)·sqrt((n+m)/(n·m))` with
`c(α) = sqrt(-0.5·ln(α/2))`. The window defaults to 500 observations (30–1000)
and `alpha` to 0.05. At least 30 samples are required on each side.

Categorical features are skipped with a `kswin_categorical_skipped` warning: a
KS test has no meaning on unordered categories, and a number without a
distribution behind it is worse than no number.

### Ensemble

Both detectors run. Drift is reported when they **agree**, or when the previous
check also detected (a sustained signal across two checks). The per-detector
signals are in `metadata.signals`; `metadata.agreement` and
`metadata.sustained` say which rule fired.

### Payload

The legacy keys are unchanged — `overall_status`, `overall_psi`, `features`,
`reference_rows`, `current_rows`, `warnings` — and with the default detector
they carry exactly the values they always have. Added: `detector`, `detected`,
`statistic`, `threshold`, `severity`, `metadata`.

### Measurements

| Metric | Type | Meaning |
|---|---|---|
| `ml.drift.psi` | gauge | Overall PSI (0.0 when the selected detector has no PSI) |
| `ml.drift.statistic` | gauge | The selected detector's statistic |
| `ml.drift.detected` | gauge | 1 when the detector fired |
| `ml.drift.detector` | counter | One per check, with the detector name as a dimension |

Hooks:

| Hook | When |
|---|---|
| `wp_mcp_ai_ml_drift_detected` | Every comparison (`$model_id`, `$payload`) |
| `wp_mcp_ai_ml_drift_alert` | The signal is significant |

Wire alerts into the existing regression/alerting surface; the monitor does not
add a second transport, and it never retrains.

### Benchmark

`Nvoos\Core\Domain\Ml\Service\Drift\DriftBenchmark` runs every detector through
four scenarios (sudden, incremental, gradual, stable) and reports MCC, mean time
to detection, false-alarm rate, and runtime. It is seeded and reproducible:

```php
$report = ( new DriftBenchmark() )->run(
	array( new PsiDriftDetector(), new KswinDriftDetector(), new PageHinkleyDriftDetector() ),
	42
);
```

**Read the stable-scenario false-alarm rate before enabling a detector.** At the
benchmark defaults, PSI with 10 bins over a 30-row window false-alarms
constantly, and Page-Hinkley's `delta = 0.005` is small relative to the sampling
error of a 60-sample baseline. Both are tunable; the benchmark exists to make
that visible rather than to flatter the defaults.

Page-Hinkley is a signal detector, not a row comparison: it consumes an ordered
error series and is available through `PageHinkleyDriftDetector` and the
benchmark, not `ml_drift_detector`.

## Semantic rulers (experimental)

A semantic ruler measures an abstract concept (urgency, risk, novelty) as a
direction in one embedding space. It is built from paired positive/negative
anchor blocks, calibrated on the 5th/95th percentiles of the anchor scores, and
scored by dot product (Proposal 198 WS7).

- **Construction.** `ConceptRulerBuilder` computes each block's local direction
  (mean positive − mean negative), L2-normalises it, and averages the
  normalised blocks. The bounds come from every anchor's projection onto the
  result. Blocks whose directions cancel, mixed dimensions, and anchor sets
  with no score spread are refused.
- **Scoring.** `ConceptRulerScorer` refuses a different embedding model or
  version (`RulerMismatchException`), a different dimension, or a ruler with no
  calibration span. An out-of-bounds raw score is clipped into [0, 1] but
  flagged `in_bounds: false`; act on the flag, not the value.
- **Storage.** `ConceptRulerStoreInterface`, with the Pro
  `WP_MCP_AI_Concept_Ruler_Store` (option `wp_mcp_ai_concept_rulers`,
  non-autoloaded, one ruler per concept, newest wins).
- **Memory salience is opt-in and inert by default.** The wake-up tool runs a
  re-ranker only when `enable_semantic_rulers` is on and a host registers
  `wp_mcp_ai_wake_up_context_salience_rerank`. No handler ships, because the
  anchors and the embedding space are estate-specific. A handler must leave the
  order unchanged for out-of-bounds scores and log them.
- **Limits.** Do not use rulers for policy, moderation, or user-facing quality
  claims. A ruler is calibrated only for the model/version and anchor set
  recorded in its `anchor_hash`; changing the embedding model invalidates it.

## Audit and SLO events

| Hook | Payload | When |
|---|---|---|
| `wp_mcp_ai_ml_event` | `$event`, `$context` | `ml.train.enqueued`, `ml.train.completed`, `ml.predict.completed`, `ml.evaluate.completed` |
| `wp_mcp_ai_ml_slo` | `$operation`, `$duration_ms`, `$context` | `ml.train`, `ml.predict`, `ml.evaluate` and their `.failed` variants |

Durations are wall-clock milliseconds. Use the SLO stream for dashboards and
the audit stream for compliance; both are actions, so they add no storage cost
until a listener records them.

## Inventory forecast migration

`inventory_forecast` keeps its deterministic fields unchanged. An additive
`model_based` block is opt-in:

```php
add_filter( 'wp_mcp_ai_inventory_forecast_model', '__return_true' );
```

When enabled, the tool fits a per-product linear regression on a zero-filled
daily series with a trend and sine/cosine weekly seasonality, reports
chronological holdout `r2`/`rmse`/`mae`, and returns `forecasted_demand`
alongside the existing `demand_forecast`. Short histories return
`available: false` with `reason: insufficient_data` (minimum 28 contiguous
days). The deterministic `demand_forecast` remains authoritative.

## Troubleshooting

| Symptom | Check |
|---|---|
| Tools missing from the assistant | PHP 8.2+, `lib/core` loaded, Advanced Analytics toolkit enabled, `wp_mcp_ai_ml_enabled` not filtered to false |
| `ml_model_too_large` | Reduce rows/features or spill threshold; serialized payload must stay under 8 MB |
| `ml_budget_exceeded` | Stay within 100k rows / 200 features / depth 12 / 100 trees (`wp_mcp_ai_ml_budget_exceeded`) |
| Async job never completes | Worker running (`bin/ml-worker.php`), RabbitMQ reachable, queue TTL not exceeded, DLQ inspected |
| `content hash does not match` | Artifact tampered or serialization format changed; retrain rather than editing storage |
| Drift always `significant` | Reference rows must come from the training window; confirm feature names match the artifact spec |
