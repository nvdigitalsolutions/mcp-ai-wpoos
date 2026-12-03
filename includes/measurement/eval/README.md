# Eval

## Purpose

Provides the complete evaluation framework — case definitions, suite collection, runner orchestration, counterfactual analysis, run persistence, and regression detection — for automated quality assessment of AI-generated outputs against verifiable expectations.

## Tier

| | |
|---|---|
| **Distribution** | Base |
| **PHP target** | 7.4+ |
| **Loaded by** | measurement bootstrap; eval suites registered via `wp_mcp_ai_register_eval_suites` |
| **Optional dependencies** | evaluator callables (LLM judge, etc.) gated at runtime; none required |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_Eval_Case` | `class-wp-mcp-ai-eval-case.php` | Eval suites, eval runner |
| `WP_MCP_AI_Eval_Suite` | `class-wp-mcp-ai-eval-suite.php` | Suite registry, eval runner |
| `WP_MCP_AI_Eval_Suite_Registry` | `class-wp-mcp-ai-eval-suite-registry.php` | Measurement bootstrap, CLI, Pro eval scheduler |
| `WP_MCP_AI_Eval_Runner` | `class-wp-mcp-ai-eval-runner.php` | CLI eval harness, Pro eval scheduler |
| `WP_MCP_AI_Eval_Run_Store` | `class-wp-mcp-ai-eval-run-store.php` | Runner, admin dashboard |
| `WP_MCP_AI_Eval_Dataset_Schema` | `class-wp-mcp-ai-eval-dataset-schema.php` | Activation, measurement bootstrap, dataset repository (E2-3/E2-6) |
| `WP_MCP_AI_Eval_Dataset_Repository` | `class-wp-mcp-ai-eval-dataset-repository.php` | Dataset/version/item/run persistence (E2-3/E2-6) |
| `WP_MCP_AI_Counterfactual_Runner` | `class-wp-mcp-ai-counterfactual-runner.php` | Eval runner (A/B variant testing) |
| `WP_MCP_AI_Eval_Regression_Detector` | `class-wp-mcp-ai-eval-regression-detector.php` | Admin dashboard, CI hooks |

## Inputs / Outputs / Neighbors

- **Reads from:** eval suite definitions (registered via `wp_mcp_ai_register_eval_suites`), verifier results, previous run data from the run store.
- **Writes to:** eval run results (persisted via `WP_MCP_AI_Eval_Run_Store`), `wp_mcp_ai_eval_suite_completed` action.
- **Upstream callers:** CLI eval commands, Pro eval scheduler, admin dashboard.
- **Downstream collaborators:** `verifiers/` (LLM judge, rule, schema), `rewards/` (reference rewards), metric collector.
- **Events fired:** `wp_mcp_ai_eval_suite_completed`.
- **Events listened to:** `wp_mcp_ai_register_eval_suites` (registration hook).

## Dataset schema

The dataset foundry owns four custom tables (Proposal 177, E2-1):

| Table | Holds |
|---|---|
| `{prefix}mcp_ai_eval_datasets` | Dataset container: unique `dataset_key`, label, creator, timestamps |
| `{prefix}mcp_ai_eval_dataset_versions` | Immutable version manifest: tag, schema hash, content hash, parent hash, item count, manifest JSON |
| `{prefix}mcp_ai_eval_items` | Content-addressed items: unique `(dataset_id, item_hash)`, split, payload JSON, provenance, `archived_at` |
| `{prefix}mcp_ai_eval_run_pins` | One comparable run per row: unique `run_id`, dataset tag/hash, prompt version, provider, model, decoding JSON, judge, repetitions, trace id |

Persistence goes through `WP_MCP_AI_Eval_Dataset_Repository`, which speaks the
core value objects (`DatasetVersion`, `EvalItem`, `EvalRunRecord`):

- A version can only be saved when every hash in its manifest is stored for that dataset; there are no foreign keys, so this check is the referential integrity.
- A stored manifest is re-validated on read and must match its `content_hash` column.
- A run can only be saved when it pins the exact version passed in, and a `run_id` cannot be reused for a different version.
- Items are archived, never deleted; historical versions keep resolving them.

The run-pin table is distinct from the option-based `WP_MCP_AI_Eval_Run_Store`
suite summaries: summaries stay coarse and per-suite; pinned runs are the
high-cardinality rows a provider matrix or local run needs.

Rules:

- The installed schema version is `wp_mcp_ai_eval_dataset_schema_version`. Bump it and add the new statement to `install()`; `dbDelta()` adds tables, columns, and indexes but never drops them.
- `install()` runs `dbDelta()` and is idempotent; activation calls it directly, and the measurement bootstrap calls `maybe_install()` so updates that skip activation still migrate.
- Items are archived via `archived_at`, never deleted. Versions are immutable; a new manifest is a new row.
- No foreign keys: `dbDelta()` does not manage them. Referential integrity is a repository-layer responsibility.
- `dbDelta()` cannot drop columns or indexes. Rolling a schema back therefore needs a manual migration; `drop_tables()` is for uninstall and test teardown only and must never run on deactivation.

## Conventions

- `WP_MCP_AI_Eval_Case` is an immutable value object: slug, label, input, expected, verifier_slug, verifier_args, metadata, target_confidence.
- `WP_MCP_AI_Eval_Suite` holds an ordered collection of cases with shared generator_context (provider/model) and tags.
- Verifier independence is enforced: the suite's `generator_context` is used by the runner to reject judges that share provenance with the generator.
- All registries follow the singleton + `boot()` + `register()` pattern consistent with the measurement layer.
- `WP_MCP_AI_Eval_Regression_Detector` compares current run scores against historical baselines from the run store.

## Tests

```bash
vendor/bin/phpunit tests/measurement/
```

Eval-specific coverage is part of the measurement test suite; the dataset schema has its own file at `tests/measurement/test-eval-dataset-schema.php`.

## Also Load

- [`.context/conventions.md`](../../../.context/conventions.md) — naming, style, PHP compat (always)
- [`.context/security-checklist.md`](../../../.context/security-checklist.md) — output escaping for eval reports (always)
- Parent folder: [`includes/measurement/README.md`](../README.md) — full measurement layer overview

## See Also

- Upstream parent: [`includes/measurement/`](../) — measurement layer
- Verifiers: [`includes/measurement/verifiers/`](../verifiers/) — LLM judge, rule, schema verifiers consumed by eval
- Rewards: [`includes/measurement/rewards/`](../rewards/) — reward functions used in eval scoring
- Budgets: [`includes/measurement/budgets/`](../budgets/) — cost envelopes for eval guardrails
