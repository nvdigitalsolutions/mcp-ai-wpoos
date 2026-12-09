# Eval

## Purpose

Provides the complete evaluation framework — case definitions, suite collection, runner orchestration, provider-matrix reporting, counterfactual analysis, run persistence, and regression detection — for automated quality assessment of AI-generated outputs against verifiable expectations.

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
| `WP_MCP_AI_Eval_Matrix_Runner` | `class-wp-mcp-ai-eval-matrix-runner.php` | Provider matrix (E2-7), baseline regression view (E2-9) |
| `WP_MCP_AI_Eval_Run_Store` | `class-wp-mcp-ai-eval-run-store.php` | Runner, admin dashboard |
| `WP_MCP_AI_Eval_Dataset_Schema` | `class-wp-mcp-ai-eval-dataset-schema.php` | Activation, measurement bootstrap, dataset repository (E2-3/E2-6) |
| `WP_MCP_AI_Eval_Dataset_Repository` | `class-wp-mcp-ai-eval-dataset-repository.php` | Dataset/version/item/run persistence (E2-3/E2-6) |
| `WP_MCP_AI_Eval_Review_Queue` | `class-wp-mcp-ai-eval-review-queue.php` | Append-only human review decisions (E2-5) |
| `WP_MCP_AI_Eval_Run_Manifest` | `class-wp-mcp-ai-eval-run-manifest.php` | Local-mode manifest validation (E2-8) |
| `WP_MCP_AI_Eval_Smoke_Repeats` | `class-wp-mcp-ai-eval-smoke-repeats.php` | Repeat runs with variance and per-case flakiness (E2-8) |
| `WP_MCP_AI_Eval_PII_Scrubber` | `class-wp-mcp-ai-eval-pii-scrubber.php` | Recursive scrub with category reporting and strict refusal |
| `WP_MCP_AI_Eval_LangSmith_Client` | `class-wp-mcp-ai-eval-langsmith-client.php` | Read-only LangSmith dataset/example client |
| `WP_MCP_AI_Eval_Item_Importer` | `class-wp-mcp-ai-eval-item-importer.php` | LangSmith and JSONL intake into stored eval items |
| `WP_MCP_AI_CLI_Eval_Command` | `includes/cli/class-wp-mcp-ai-cli-eval-command.php` | `wp mcp-ai eval import-langsmith`, `import-jsonl`, `version` |
| `WP_MCP_AI_Counterfactual_Runner` | `class-wp-mcp-ai-counterfactual-runner.php` | Eval runner (A/B variant testing) |
| `WP_MCP_AI_Eval_Regression_Detector` | `class-wp-mcp-ai-eval-regression-detector.php` | Admin dashboard, CI hooks |

## Inputs / Outputs / Neighbors

- **Reads from:** eval suite definitions (registered via `wp_mcp_ai_register_eval_suites`), verifier results, previous run data from the run store.
- **Writes to:** eval run results (persisted via `WP_MCP_AI_Eval_Run_Store`), `wp_mcp_ai_eval_suite_completed` action.
- **Upstream callers:** CLI eval commands, Pro eval scheduler, admin dashboard.
- **Downstream collaborators:** `verifiers/` (LLM judge, rule, schema), `rewards/` (reference rewards), metric collector.
- **Events fired:** `wp_mcp_ai_eval_suite_completed`, `wp_mcp_ai_eval_matrix_completed`.
- **Events listened to:** `wp_mcp_ai_register_eval_suites` (registration hook).

## Dataset schema

The dataset foundry owns five custom tables (Proposal 177, E2-1/E2-5):

| Table | Holds |
|---|---|
| `{prefix}mcp_ai_eval_datasets` | Dataset container: unique `dataset_key`, label, creator, timestamps |
| `{prefix}mcp_ai_eval_dataset_versions` | Immutable version manifest: tag, schema hash, content hash, parent hash, item count, manifest JSON |
| `{prefix}mcp_ai_eval_items` | Content-addressed items: unique `(dataset_id, item_hash)`, split, payload JSON, provenance, `archived_at` |
| `{prefix}mcp_ai_eval_run_pins` | One comparable run per row: unique `run_id`, dataset tag/hash, prompt version, provider, model, decoding JSON, judge, repetitions, trace id |
| `{prefix}mcp_ai_eval_reviews` | Append-only review events: `(dataset_id, item_hash)`, decision, rubric version, reviewer, note, `decided_at` |

Persistence goes through `WP_MCP_AI_Eval_Dataset_Repository`, which speaks the
core value objects (`DatasetVersion`, `EvalItem`, `EvalRunRecord`):

- A version can only be saved when every hash in its manifest is stored for that dataset; there are no foreign keys, so this check is the referential integrity.
- A stored manifest is re-validated on read and must match its `content_hash` column.
- A run can only be saved when it pins the exact version passed in, and a `run_id` cannot be reused for a different version.
- Items are archived, never deleted; historical versions keep resolving them.

The run-pin table is distinct from the option-based `WP_MCP_AI_Eval_Run_Store`
suite summaries: summaries stay coarse and per-suite; pinned runs are the
high-cardinality rows a provider matrix or local run needs.

## Review queue (E2-5)

`WP_MCP_AI_Eval_Review_Queue` records human decisions against content hashes.
A decision is an **event**, not a status column: every accept or reject appends
a row, so a reversal keeps both the old and the new reason.

| Method | Behaviour |
|---|---|
| `record()` | Appends `accepted` or `rejected`. Accepting requires a rubric version; rejecting does not. A reviewer id is always required. The item must be an active (non-archived) member of the dataset. |
| `decision()` | Latest decision for one item, or `null` when it has never been reviewed. |
| `history()` | All decisions for one item, newest first. |
| `pending()` | Active items with no decision ever recorded, oldest first. Returns identifiers only; the caller fetches the body through the repository. |
| `counts()` | Current state per dataset. Uses the latest `MAX(id)` per item, so a reversed rejection does not inflate the totals. |

Because the key is `(dataset_id, item_hash)` and items are content-addressed,
a review is stable across versions: an item reviewed once keeps its decision in
every later version that still contains it. Archived items cannot be reviewed.

## Local mode and smoke repeats (E2-8)

`WP_MCP_AI_Eval_Run_Manifest` validates the `nvoos.eval.run-manifest.v1`
document: hardware, runtime (backend, version, image digest), model (repo,
revision, quantization, context length), decoding, execution (batch size,
parallelism, repeats), and `paid_calls = 0`. An invalid manifest returns a
`WP_Error` whose `fields` data lists every path that failed, so a caller can fix
them in one pass.

`WP_MCP_AI_Eval_Smoke_Repeats` runs the same suite N times (1–10) and reports:

- per repeat: pass rate, passed/total, errors, cost, duration;
- `mean_pass_rate`, `variance_pp` (population variance, pp²), `stddev_pp`, and
  `range_pp` (percentage points);
- `flaky_cases`, `stable_passes`, `stable_failures`, and one row per case.

The filled manifest carries the `smoke` block and the actual repeat count. A
single run cannot show flakiness; that is what the repeats are for. A run that
reports any per-case cost is refused (`smoke_paid_calls`): local mode is
zero-paid-call by definition.

```php
$smoke  = new WP_MCP_AI_Eval_Smoke_Repeats();
$report = $smoke->run( $suite, $generator, array( 'manifest' => $manifest, 'repeats' => 3 ) );

if ( '' !== $report['error'] ) {
	return $report;
}

$manifest = $report['manifest']; // carries smoke and the actual repeat count.
```

Rules:

- The installed schema version is `wp_mcp_ai_eval_dataset_schema_version`. Bump it and add the new statement to `install()`; `dbDelta()` adds tables, columns, and indexes but never drops them.
- `install()` runs `dbDelta()` and is idempotent; activation calls it directly, and the measurement bootstrap calls `maybe_install()` so updates that skip activation still migrate.
- Items are archived via `archived_at`, never deleted. Versions are immutable; a new manifest is a new row.
- No foreign keys: `dbDelta()` does not manage them. Referential integrity is a repository-layer responsibility.
- `dbDelta()` cannot drop columns or indexes. Rolling a schema back therefore needs a manual migration; `drop_tables()` is for uninstall and test teardown only and must never run on deactivation.

## LangSmith and JSONL intake

The importer maps an external record to the item contract, scrubs every string,
validates the item, and stores it content-addressed. Re-importing the same
record is a duplicate, not a second item.

- **Auth and host.** `X-Api-Key`; base URL `https://api.smith.langchain.com` (override for self-hosted or EU). Page size is capped at 100 by the API.
- **Version pin.** `as_of` reads the dataset as it existed at a timestamp; the importer records it in `metadata.langsmith.as_of`.
- **Mapping.** `inputs`/`outputs` become `input`/`expected_output`; `inputs`/`outputs` are also accepted in JSONL. An example without a non-empty expected output is reported, not stored.
- **Provenance.** LangSmith items record `source=langsmith`, the example id, the source trace/run id, and the example creation time.
- **PII.** Every string in input, expected output, metadata, and provenance is scrubbed with `WP_MCP_AI_Pii_Filter`. Card and SSN shapes refuse the item by default; `--strict` refuses any redaction. Refused items are never stored.
- **Stable ids.** LangSmith ids derive from the example id; JSONL uses a supplied valid id or the payload hash.

```bash
# LangSmith (page size 100; key from LANGSMITH_API_KEY)
wp mcp-ai eval import-langsmith --target=support-agent/golden --dataset=support-agent/golden \
  --split=train --flow=booking --as-of=2026-12-01T00:00:00Z

# JSONL
wp mcp-ai eval import-jsonl --target=support-agent/golden --file=./golden.jsonl

# Pin the imported items as an immutable version
wp mcp-ai eval version --dataset=support-agent/golden --tag=2026-12-03.1
```

## Provider matrix (E2-7 / E2-9)

`WP_MCP_AI_Eval_Matrix_Runner` runs one suite across several provider/model
targets. It is a report over the existing runner, not a second harness.

- **Targets.** Each target carries `provider` and `model`; the id is
  `provider:model`. Duplicate ids are refused.
- **Factory.** The caller supplies `callable( array $target ): callable`; the
  returned callable is the per-case generator the runner already expects.
- **Cells.** One row per target × case with pass, score, confidence, latency,
  cost, abstention, and error.
- **Pass rate.** Every case is in the denominator; a generator or verifier error
  is a failure, not a skipped case. The rate is reported with a Wilson interval
  from `Nvoos\Core\Domain\Service\Eval\WilsonInterval`.
- **Budget.** Checked before each case, so a suite stops at the next case
  boundary. A budget of `0` permits no spend. A provider that does not report
  `cost_usd` cannot be budgeted.
- **Winners.** Per case, by pass, then score, then lower latency, then target id.
- **Baseline.** Accepts a prior matrix report, `target => case => bool`, or a
  flat `case => bool` map. Regressions and improvements are reported per cell.
- **Persistence.** Opt-in `persist` records one run-store summary per target
  under `<suite>__<provider>_<model>`.

```php
$matrix = new WP_MCP_AI_Eval_Matrix_Runner();
$report = $matrix->run(
    $suite,
    array(
        array( 'provider' => 'openai', 'model' => 'gpt-x' ),
        array( 'provider' => 'anthropic', 'model' => 'claude-y' ),
    ),
    static function ( array $target ): callable {
        return static function ( $case, array $context ) use ( $target ) {
            return array( 'output' => generate( $target, $case ), 'cost_usd' => 0.0 );
        };
    },
    array( 'budget_usd' => 5.0, 'baseline' => $previous_report )
);
```

## Conventions

- `WP_MCP_AI_Eval_Case` is an immutable value object: slug, label, input, expected, verifier_slug, verifier_args, metadata, target_confidence.
- `WP_MCP_AI_Eval_Suite` holds an ordered collection of cases with shared generator_context (provider/model) and tags.
- Verifier independence is enforced: the suite's `generator_context` is used by the runner to reject judges that share provenance with the generator.
- All registries follow the singleton + `boot()` + `register()` pattern consistent with the measurement layer.
- `WP_MCP_AI_Eval_Regression_Detector` compares current run scores against historical baselines from the run store.
- The matrix runner does not re-implement verification: it calls `WP_MCP_AI_Eval_Runner` once per target and aggregates the case reports.
- A matrix cell is never dropped silently: a missing generator or verifier result becomes an error cell with a code.
- Imported items are validated through `EvalItemValidator`; an item that fails the contract is reported, never partially stored.
- The importer returns a report (`imported`, `duplicates`, `refused`, `errors`, `redactions`, `categories`, `item_hashes`); callers version the dataset from those hashes.

## Tests

```bash
vendor/bin/phpunit tests/measurement/
```

Eval-specific coverage is part of the measurement test suite; the dataset schema has its own file at `tests/measurement/test-eval-dataset-schema.php`, the review queue at `tests/measurement/test-eval-review-queue.php`, the smoke repeats at `tests/measurement/test-eval-smoke-repeats.php`, and the matrix runner at `tests/measurement/test-eval-matrix-runner.php`.

## Also Load

- [`.context/conventions.md`](../../../.context/conventions.md) — naming, style, PHP compat (always)
- [`.context/security-checklist.md`](../../../.context/security-checklist.md) — output escaping for eval reports (always)
- Parent folder: [`includes/measurement/README.md`](../README.md) — full measurement layer overview

## See Also

- Upstream parent: [`includes/measurement/`](../) — measurement layer
- Verifiers: [`includes/measurement/verifiers/`](../verifiers/) — LLM judge, rule, schema verifiers consumed by eval
- Rewards: [`includes/measurement/rewards/`](../rewards/) — reward functions used in eval scoring
- Budgets: [`includes/measurement/budgets/`](../budgets/) — cost envelopes for eval guardrails
