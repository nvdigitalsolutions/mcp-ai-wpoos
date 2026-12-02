# Laravel Queue Jobs

## Purpose

The single queued job that runs one framework-agnostic tool on a Laravel queue,
including the durable status row the host can inspect after the request ends.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `NvoosToolJob` | Carries a stable job ID, a handler class name, and a serialized payload; resolves the handler from the container and records lifecycle status |
| `TrainMlModelJob` | Carries a serialized `TrainingRequest` and runs `MlService::train()` on the worker; one attempt to avoid duplicate models |

## Inputs / Outputs / Neighbors

- **Reads from:** the serialized payload and job ID written by `Adapter\QueueClient::enqueue()`.
- **Writes to:** the job's status row as it is queued, started, completed, or failed.
- **Upstream callers:** `../Adapter/QueueClient.php`, through the core `QueueClientInterface`.
- **Downstream collaborators:** `Application/Tool/ToolRegistry` via the resolved handler.

## Conventions

- One job class for every tool invocation; the handler is resolved from the container.
- The payload is the tool's arguments array, serialized by the adapter — no closures, no objects.
- Status transitions are written where the queue can observe them, not held in memory.
- An unbuildable handler fails with a recorded reason rather than a fatal.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md) — the queue client that dispatches this job
- [`../ServiceProvider/README.md`](../ServiceProvider/README.md) — container lifetimes the job depends on
- [`../../../core/src/Application/README.md`](../../../core/src/Application/README.md) — the tool registry
