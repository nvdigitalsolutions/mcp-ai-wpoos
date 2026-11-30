# WordPress-Native Tools

## Purpose

WordPress-specific tool implementations that must touch WordPress APIs, plus the
anti-corruption adapter that exposes legacy tools to the core registry.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/wordpress-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, WordPress core |
| **Optional dependencies** | whichever plugin a specific tool integrates with |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `LegacyToolAdapter` | Duck-typed wrapper that presents any legacy tool object through `Nvoos\Core` `ToolInterface` |
| `CreateAssistantTool`, `CreateAssistantValidatedTool` | Create and validate assistant CPT records, meta, and attachments |
| `AggregateAgentResultsTool`, `DelegateToA2aAgentTool` | Agent-team aggregation and A2A delegation |
| `ProbeChatTool`, `QueryMeshIntelligentTool`, `VisualizeWorkflowMetricsTool` | Chat probing, mesh queries, workflow metrics |
| `EvolveHarnessTool` | Harness evolution |
| `ImageAltTextOptimizerTool`, `ImageFormatBatchConverterTool`, `MediaLibraryOptimizerTool`, `VectorizeImageTool` | Media pipeline operations |
| `PerformanceOptimizerAssistantTool`, `RunGeminiManagedAgentTool` | Assistant- and provider-specific workflows |

## Inputs / Outputs / Neighbors

- **Reads from:** posts, post meta, options, attachments, users, cron, and the legacy registries these tools wrap.
- **Writes to:** CPT rows, post meta, attachments and their metadata, and scheduled jobs.
- **Upstream callers:** `includes/bootstrap/oos-bridge.php` registers these with the core registry.
- **Downstream collaborators:** `../../../core/src/Domain/Contract/` and, for legacy tools, `LegacyToolAdapter`.

## Conventions

- A tool belongs here only when it cannot be framework-agnostic; pure logic belongs in `../../../core/src/Tool/`.
- `LegacyToolAdapter` stays duck-typed: the legacy interface is ABSPATH-guarded and cannot be referenced from the package.
- Capability enforcement stays with the legacy tool and the WordPress registry; the adapter does not duplicate it.
- Slug and parameter schema are the published contract; rename only with a back-compat alias.

## Tests

There is no package-local suite. The adapter contract tests live in the plugin
suite; tool wrappers are exercised through `tests/` at the repository root.

```bash
vendor/bin/phpunit tests/test-wp-options-store.php
vendor/bin/phpunit tests/test-wp-http-client.php
```

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md) — the contracts these tools are registered against
- [`../../../core/src/Tool/README.md`](../../../core/src/Tool/README.md)
- [`../../../../includes/bootstrap/oos-bridge.php`](../../../../includes/bootstrap/oos-bridge.php) — registration
