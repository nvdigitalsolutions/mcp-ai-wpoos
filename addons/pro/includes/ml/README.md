# Pro / ML

## Purpose

WordPress-facing ML integration: the service that trains, persists, predicts,
and evaluates models, and the shared trait used by the four ML tools.

The algorithm implementations live in `lib/core/src/Infrastructure/Ml`; this
folder contains only WordPress orchestration and capability gating.

## Files

| File | Purpose |
|---|---|
| `class-wp-mcp-ai-ml-service.php` | Train → holdout evaluation → refit → persist; load/predict; evaluate; list |
| `class-wp-mcp-ai-ml-eval-suite.php` | Registers `ml-model-quality` and records run summaries for the regression detector |
| `class-wp-mcp-ai-ml-harness-bridge.php` | Opt-in learned tool-scorer filter; inert without a `tool-scorer` model |
| `trait-wp-mcp-ai-ml-tool.php` | Availability, toolkit metadata, capability flags, row sanitisation, parameter sanitisation |

## Tools

| Tool | Slug | Capability |
|---|---|---|
| Train | `ml_train` | `manage_options`, write |
| Predict | `ml_predict` | `manage_options`, read-only |
| Evaluate | `ml_evaluate` | `manage_options`, read-only |
| List models | `ml_list_models` | `manage_options`, read-only |

All four are tagged `data_analytics` via `get_definition()` and registered in
`wp_mcp_ai_pro_register_tools()` only when the Advanced Analytics toolkit is
enabled.

## Storage

The model store adapter is
`lib/wordpress-adapter/src/Adapter/MlModelStore.php`. It uses the private CPT
`wp_mcp_ai_ml_model`, stores the serialised artifact in `post_content`, and
keeps aliases in the `wp_mcp_ai_ml_model_aliases` option. The `champion` alias
cannot be deleted without an explicit force.

## Requirements

- PHP 8.2+ (the `lib/core` autoloader bails below 8.2).
- The complete build with `lib/core` present.
- Advanced Analytics toolkit enabled.

## Harness integration

- `ml-model-quality` is registered on `wp_mcp_ai_register_eval_suites` with the `ml_model` artifact type.
- `WP_MCP_AI_ML_Eval_Suite::record_model_run()` writes pass/error rates to `WP_MCP_AI_Eval_Run_Store`; `WP_MCP_AI_Eval_Regression_Detector` supplies the baseline comparison.
- The learned tool scorer is gated by the `wp_mcp_ai_ml_tool_scorer_enabled` filter or the `enable_ml_tool_scorer` setting, and requires a model promoted to the `tool-scorer` alias. Every failure path returns the incoming score unchanged.

## See Also

- [`../../../lib/core/src/Infrastructure/Ml/README.md`](../../../../lib/core/src/Infrastructure/Ml/README.md).
- Proposal 176 implementation plan:
  `docs/project/proposals/176-classical-ml-engine-implementation-plan.md`.
