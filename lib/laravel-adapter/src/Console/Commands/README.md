# Laravel / Console / Commands

## Purpose

Artisan commands for operating the ML store from a shell: list models, train
from a JSON rows file, evaluate against labelled rows, and promote an alias.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `illuminate/console`, `nvoos/core` |
| **License** | Proprietary |

## Public Surface

| Command | Signature | Purpose |
|---|---|---|
| `MlModelsCommand` | `ml:models {--algorithm=} {--limit=50}` | List stored artifacts |
| `MlTrainCommand` | `ml:train {--algorithm=} {--rows=} {--target=} {--features=*} {--params=} {--seed=}` | Train from a JSON rows file |
| `MlEvaluateCommand` | `ml:evaluate {model} {--rows=} {--target=}` | Score a stored model |
| `MlPromoteCommand` | `ml:promote {model} {alias}` | Point an alias at an artifact |

`ml:train` and `ml:evaluate` read a JSON array of row objects from `--rows`;
`--params` is a JSON object. The commands resolve the shared `MlService` from
the container, so storage, tenant scope, and cache follow the host config.

## Inputs / Outputs / Neighbors

- **Reads from:** the filesystem (`--rows`), the model store, and the shared ML
  service.
- **Writes to:** model artifacts and aliases through `MlService`; stdout tables.
- **Upstream callers:** `php artisan`; registered by `NvoosServiceProvider`
  only when the application is running in the console.
- **Downstream collaborators:** `Nvoos\Core\Application\Ml\MlService` and
  `Nvoos\Laravel\Adapter\EloquentMlModelStore`.
- **Events fired:** none.

## Conventions

- Commands validate their input and return `self::FAILURE` with a readable
  message rather than throwing on a bad file or option.
- No row data is echoed; only ids, metrics, and warnings are printed.
- Training is synchronous in the command; queue it with `TrainMlModelJob` for
  background runs.

## Tests

```bash
cd lib/laravel-adapter
vendor/bin/phpunit --configuration phpunit.xml --filter MlCommandsTest
```

Covers the empty-store listing, training from a temporary JSON file, and alias
promotion.

## Also Load

- [`../../Jobs/README.md`](../../Jobs/README.md) — queued training.
- [`../../Adapter/README.md`](../../Adapter/README.md) — the store the commands
  resolve.
- `docs/project/proposals/176-classical-ml-engine-implementation-plan.md` —
  E10 scope.
