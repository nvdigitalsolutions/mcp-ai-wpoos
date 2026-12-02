# Pro / ML

## Purpose

WordPress orchestration for the classical-ML engine: training, model persistence, prediction, evaluation, and the opt-in learned tool scorer — and nothing else.

The algorithm implementations live in `lib/core/src/Infrastructure/Ml`; this folder contains only WordPress-facing integration, capability gating, and artifact-storage wiring.

## Tier

| | |
|---|---|
| **Distribution** | Pro |
| **PHP target** | 8.2+ |
| **Loaded by** | `addons/pro/mcp-ai-wpoos-pro.php` — the service, eval suite, and harness bridge are required in `wp_mcp_ai_pro_init()`; the trait and service are also required from `wp_mcp_ai_pro_register_tools()` when the Advanced Analytics toolkit is enabled |
| **Optional dependencies** | none at runtime; the complete build with `lib/core` present, plus the `enable_advanced_analytics_toolkit` setting |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_ML_Service` | `class-wp-mcp-ai-ml-service.php` | `ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models`, `WP_MCP_AI_ML_Eval_Suite` |
| `WP_MCP_AI_ML_Eval_Suite` | `class-wp-mcp-ai-ml-eval-suite.php` | `wp_mcp_ai_register_eval_suites` |
| `WP_MCP_AI_ML_Harness_Bridge` | `class-wp-mcp-ai-ml-harness-bridge.php` | the learned tool-scorer filter |
| `WP_MCP_AI_ML_Training_Data` | `class-wp-mcp-ai-ml-training-data.php` | provider registry used by `ml_train` when `source` is not `rows` |
| Providers | `providers/` | read-only order, inventory, metric-event, and CRM datasets |
| `WP_MCP_AI_ML_Promotion_Gate` | `class-wp-mcp-ai-ml-promotion-gate.php` | admission/verification gates used by the harness bridge, operators, and future surfaces |
| `WP_MCP_AI_ML_Drift_Monitor` | `class-wp-mcp-ai-ml-drift-monitor.php` | `WP_MCP_AI_ML_Service::drift_check()` |
| `WP_MCP_AI_ML_Outcome_Trainer` | `class-wp-mcp-ai-ml-outcome-trainer.php` | weekly cron that retrains the tool scorer from acceptance history |
| `WP_MCP_AI_ML_Tool_Trait` | `trait-wp-mcp-ai-ml-tool.php` | the five ML tool classes under `addons/pro/includes/tools/analytics/` |

Stable contract: the five tool slugs (`ml_train`, `ml_predict`, `ml_evaluate`, `ml_list_models`, `ml_job_status`), the `ml_model` eval artifact type, the artifact schema version exposed as `ModelArtifact::SCHEMA_VERSION`, and the `wp_mcp_ai_ml_promotion_log` / `wp_mcp_ai_ml_admitted_aliases` options.

## Inputs / Outputs / Neighbors

- **Reads from:** tool arguments (row maps, algorithm, hyperparameters), stored model artifacts through `MlModelStore`, and the `enable_advanced_analytics_toolkit` setting.
- **Writes to:** the private `wp_mcp_ai_ml_model` post type via `MlModelStore`, the `wp_mcp_ai_ml_model_aliases` option, and eval run summaries through the Base eval run store.
- **Upstream callers:** the four ML tools, the eval-suite registry, and the tool-scorer filter.
- **Downstream collaborators:** `lib/core` (`Domain/Ml`, `Infrastructure/Ml`, `Domain/Contract`), `lib/wordpress-adapter` (`MlModelStore`), and the Base eval/measurement subsystem.
- **Events fired:** `wp_mcp_ai_ml_event` (audit), `wp_mcp_ai_ml_slo` (train/predict/evaluate durations), `wp_mcp_ai_ml_drift_detected` / `wp_mcp_ai_ml_drift_alert`, `wp_mcp_ai_ml_model_promoted`, and `wp_mcp_ai_ml_outcome_training_completed`.
- **Events listened to:** `wp_mcp_ai_register_eval_suites`, the opt-in tool-scorer setting/filter, and the weekly `wp_mcp_ai_ml_outcome_training_tick` cron.

## Conventions

- **No algorithms here.** Estimators, math primitives, metrics, and serialisation live in `lib/core`; this folder only orchestrates them and stores the result.
- **Availability is explicit.** `WP_MCP_AI_ML_Service::is_available()` requires the Advanced Analytics toolkit, PHP 8.2+, and a loaded `EstimatorFactory`; unavailable callers receive a typed reason.
- **Training is train → holdout → refit.** With at least 20 complete rows the service evaluates on a holdout split before refitting on the full set, and labels the result `holdout_evaluation` or `training_metrics_only` so callers can tell the two apart.
- **The harness bridge is opt-in and fail-safe.** It requires a model promoted to the `tool-scorer` alias, refuses to score unless that alias was admitted by the promotion gate (filter `wp_mcp_ai_ml_tool_scorer_require_admission`, default true), and returns the incoming score unchanged on every failure path.
- **Promotion uses the existing lifecycle.** `WP_MCP_AI_ML_Promotion_Gate` runs structural/PII/marginal-gain admission and eval-history verification before calling the model store's `promote()`. It does not bypass or duplicate the store alias map.
- **Outcome training is opt-in and lock-guarded.** The weekly trainer reads chain acceptance history, labels predicted tools by whether they were executed, and retrains through the gated bridge; it records the last report in `wp_mcp_ai_ml_outcome_training_last`.
- **Artifacts are JSON, never PHP objects.** Persistence goes through `JsonModelSerializer`; there is no `unserialize()` path.

## Tests

```bash
vendor/bin/phpunit addons/pro/tests/test-ml-harness.php
vendor/bin/phpunit addons/pro/tests/test-ml-tools.php
vendor/bin/phpunit addons/pro/tests/test-ml-promotion-gate.php
vendor/bin/phpunit addons/pro/tests/test-ml-outcome-trainer.php
```

The engine itself is covered by the package suite:

```bash
cd lib/core && php -d extension=fileinfo vendor/bin/phpunit --no-coverage tests/Unit/Domain/Ml tests/Unit/Infrastructure/Ml
```

The Pro slice is deliberately thin: one integration test covers registration, the inert scorer, and a migrated analytics tool, while the algorithm math and serialiser edge cases are covered in `lib/core`.

## Also Load

- [`.context/conventions.md`](../../../../.context/conventions.md) — naming + style (always)
- [`.context/security-checklist.md`](../../../../.context/security-checklist.md) — row sanitisation and output escaping (always)
- [`.context/tool-registry.md`](../../../../.context/tool-registry.md) — canonical tool envelope
- [`.context/pro-vs-base.md`](../../../../.context/pro-vs-base.md) — why the engine lives in `lib/core` and the WordPress orchestration lives here
- [`CLAUDE.md`](../../../../CLAUDE.md) — PHP compatibility and tool patterns

## See Also

- Engine: [`lib/core/src/Infrastructure/Ml/README.md`](../../../../lib/core/src/Infrastructure/Ml/README.md)
- Domain vocabulary: [`lib/core/src/Domain/Ml/README.md`](../../../../lib/core/src/Domain/Ml/README.md)
- Store adapter: [`lib/wordpress-adapter/src/Adapter/MlModelStore.php`](../../../../lib/wordpress-adapter/src/Adapter/MlModelStore.php)
- Proposal 176: `docs/project/proposals/176-classical-ml-engine-implementation-plan.md`
