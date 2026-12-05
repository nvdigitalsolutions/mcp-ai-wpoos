# Application

## Purpose

The orchestration layer — the agentic loop, provider routing, tool lifecycle,
guards, and workflow execution — coordinating domain contracts without any
framework-specific code.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Domain/` contracts; behaviour is injected |
| **Optional dependencies** | none |

## Public Surface

Fifteen subfolders; the load-bearing entry points are `ChatOrchestrator`,
`ProviderRouter`, `ToolRegistry`, `SkillRegistry`, and `MlService`.

| Folder | Files | Key classes |
|---|---|---|
| `Chat/` | 4 | `ChatOrchestrator` (agentic loop), `CompactionProvider`, `ToolResultSanitizer`, `TraceCapture` |
| `Commerce/` | 1 | `CommerceMigrator` |
| `Document/` | 2 | `InvoiceDocument`, `PdfDocumentComposer` |
| `Media/` | 12 | Image/audio/video inputs, derived assets, vision OCR, `GeneratedMediaPersister` |
| `Ml/` | 1 | `MlService` (shared train/predict/evaluate/promote orchestration) |
| `Okf/` | 1 | `HybridKnowledgeRouter` |
| `OpenAi/` | 7 | OpenAI-compatible facade: `OpenAiChatRequest`, `OpenAiRawDispatcher`, `OpenAiChatResponse`, `OpenAiModelCatalogue`, `OpenAiError`, `OpenAiSseEncoder` |
| `Orchestration/` | 1 | `AutonomousCircuitBreaker` |
| `Provider/` | 5 | `ProviderRouter`, `CascadeRouter`, `ProviderHealthTracker`, `CompletionRequest`, `JsonPayload` |
| `Security/` | 4 | `InputGuard`, `OutputGuard`, `PostureEvaluator`, `PostureScorer` |
| `Session/` | 3 | `SessionLog`, `SessionEvent`, `SessionTelemetry` |
| `Skill/` | 1 | `SkillRegistry` |
| `Tool/` | 8 | `ToolRegistry`, `ChatProfileGuard`, `NecessityGuard`, `ReadOnlyToolGuard`, `ToolScope`, `ToolReadiness`, `ToolClassScanner`, `ToolkitParityDecisions` |
| `Toolkit/` | 1 | `ToolkitResearchService` |
| `Workflow/` | 2 | `WorkflowExecutor`, `TemplateResolver` |

## Inputs / Outputs / Neighbors

- **Reads from:** domain contracts supplied by the host adapter — settings, content, files, queues, auth.
- **Writes to:** nothing directly; it returns envelopes and emits domain events for the adapter to persist or dispatch.
- **Upstream callers:** `includes/bootstrap/oos-bridge.php`, the Laravel app skeleton, and every platform adapter.
- **Downstream collaborators:** `Domain/Contract/` and, through injected ports, `Infrastructure/`.
- **Events fired:** domain events from `Domain/Event/`, dispatched through `EventDispatcherInterface`.

## Conventions

- No framework code and no globals; every collaborator arrives through the constructor.
- The agentic loop is the only place tool execution is sequenced — tools never call each other.
- Guards (`Tool/`, `Security/`) are invoked by the orchestrator before or after a tool, never inside a tool.
- Typed results: `ToolRegistry::executeResult()` returns a `ToolResult` for any tool, and `ToolRegistry::toResult()` is the single place a platform error becomes a `DomainError`.
- Streaming is expressed as callbacks over the ORCHESTRATOR's event stream; the transport lives in `Infrastructure/Streaming/`.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Application/
```

Run from `lib/core/`.

## Also Load

- [`../Domain/Contract/README.md`](../Domain/Contract/README.md) — interfaces consumed here
- [`../Infrastructure/README.md`](../Infrastructure/README.md) — clients, streaming, cost, and stores
- [`../Infrastructure/Provider/README.md`](../Infrastructure/Provider/README.md) — provider clients registered by the router
- [`../Tool/README.md`](../Tool/README.md) — capabilities the registry exposes
- [`../../../../.context/cross-platform-extraction.md`](../../../../.context/cross-platform-extraction.md)
- [`../../../../docs/project/proposals/cross-platform-extraction-architecture.md`](../../../../docs/project/proposals/cross-platform-extraction-architecture.md)
