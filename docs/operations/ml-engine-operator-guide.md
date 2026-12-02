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
| `ml_train` | Train and store an artifact | `algorithm`, `rows` or `source`, `label_key`, `feature_keys`, `params`, `seed`, `async`, `priority`, `idempotency_key` |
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
3. **Admit** it only when it passes structural, PII, and marginal-gain checks.
4. **Verify** it against the eval run history (regression detector).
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
compares a current window against training-time rows with the population
stability index (PSI):

- `stable` — no feature crosses the moderate band.
- `moderate` — at least one feature in the moderate band.
- `significant` — at least one feature in the significant band.

Each comparison records the `ml.drift.psi` gauge in
`WP_MCP_AI_Metric_Event_Store` with the model id, status, and significant
feature names. Hooks:

| Hook | When |
|---|---|
| `wp_mcp_ai_ml_drift_detected` | Every comparison (`$model_id`, `$payload`) |
| `wp_mcp_ai_ml_drift_alert` | Overall status is `significant` |

Wire alerts into the existing regression/alerting surface; the monitor does not
add a second transport.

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
