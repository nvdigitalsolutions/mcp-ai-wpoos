# Infrastructure

## Purpose

Concrete, framework-neutral implementations of the engine's ports — provider
clients, SSE streaming, cost calculation, JSON-backed stores, and filesystem
binding — as distinct from the platform adapters under `lib/*-adapter/`.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | domain contracts only; transport is injected |
| **Optional dependencies** | none |

## Public Surface

| Folder | Contents |
|---|---|
| `Provider/` | 16 provider clients plus `AbstractProviderClient` — OpenAI, Anthropic, Gemini, Gemini Live, OpenAI Realtime, Ollama, LM Studio, DeepSeek, Kimi, Baseten, Cloudflare, DigitalOcean, HuggingFace, NVIDIA NIM, OpenRouter, OpenAI-compatible |
| `Streaming/` | `SseHandler` and `PlatformFlushInterface` |
| `Cost/` | `CostCalculator` |
| `Audit/` | `InMemoryAuditChainStore` — non-durable chain store for tests and single-request chains |
| `Http/` | `MultipartBody` |
| `Cloudways/` | `CloudwaysClient` |
| `Google/` | `GoogleCalendarClient` |
| `Gtmetrix/` | `GtmetrixClient` |
| `Okf/` | `FilesystemBundleLocator`, `FilesystemBundleRoot` |
| `PaperStore/` | `JsonPaperStore` |
| `Profession/` | `CachedProfessionRepository` |
| `Schedule/` | `JsonScheduleStore` |
| `Session/` | `JsonAutonomousSessionStore`, `JsonExecutionHistoryStore` |
| `Token/` | `TokenBudgetManager` |

## Inputs / Outputs / Neighbors

- **Reads from:** API keys and base URLs via `SettingsStoreInterface`; HTTP via `HttpClientInterface`; files for the JSON-backed stores and OKF bundles.
- **Writes to:** outbound HTTP requests, SSE frames through the platform flush callback, and JSON files owned by the store implementations.
- **Upstream callers:** `Application/Provider/ProviderRouter`, `Application/Chat/ChatOrchestrator`, and tools that receive a client by constructor.
- **Downstream collaborators:** `Domain/Contract/` only.

## Conventions

- One class per file; every collaborator is constructor-injected.
- Provider clients extend `AbstractProviderClient`, which owns shared request, auth, and response handling. A new provider is a subclass plus a registration line in `ProviderRouter`.
- Stores keep serialisation in one place and never reach for a platform API.
- No WordPress symbols. Host-specific counterparts live in `lib/wordpress-adapter/src/Adapter/`.
- Streaming never echoes directly — it calls the `PlatformFlushInterface` contract, so FPM, CLI, and Octane hosts share the same handler.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Infrastructure/
```

Run from `lib/core/`.

## Also Load

- [`Provider/README.md`](Provider/README.md)
- [`../Domain/Contract/README.md`](../Domain/Contract/README.md)
- [`../Application/README.md`](../Application/README.md)
- [`../../../../.context/cross-platform-extraction.md`](../../../../.context/cross-platform-extraction.md)
- [`../../../../docs/project/proposals/cross-platform-extraction-architecture.md`](../../../../docs/project/proposals/cross-platform-extraction-architecture.md)
