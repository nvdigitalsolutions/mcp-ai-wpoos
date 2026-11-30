# Craft Queue Jobs

## Purpose

The single queued job that runs one framework-agnostic tool on Craft's Yii
queue when the core asks for asynchronous execution.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/craft-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `craftcms/cms` v4 or v5 |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `NvoosToolJob` | Carries a handler class name and a serialized payload; resolves and invokes the handler when the queue runner processes the job |

## Inputs / Outputs / Neighbors

- **Reads from:** the serialized payload written by `Adapter\QueueClient::enqueue()`.
- **Writes to:** whatever the handler writes; the job itself persists nothing.
- **Upstream callers:** `../Adapter/QueueClient.php`, through the core `QueueClientInterface`.
- **Downstream collaborators:** `Application/Tool/ToolRegistry` via the resolved handler.

## Conventions

- One job class for every tool invocation; no per-tool job subclasses.
- The job carries data, never logic — resolution and invocation are the whole body.
- Payloads cross the queue as arrays: the adapter serializes, the job deserializes.
- A failed handler fails the job so the queue's retry policy applies unchanged.

## Tests

```bash
php ../core/vendor/bin/phpunit -c phpunit.xml --no-coverage
```

Run from `lib/craft-adapter/`.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md) — the queue client that dispatches this job
- [`../../../core/src/Application/README.md`](../../../core/src/Application/README.md) — the tool registry
- [`../../../core/src/Infrastructure/README.md`](../../../core/src/Infrastructure/README.md)
