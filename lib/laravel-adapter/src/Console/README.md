# Laravel / Console

## Purpose

Console surface for the Laravel adapter. The folder groups Artisan commands
under `Commands/`; it holds no runtime logic of its own.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `illuminate/console` |
| **License** | Proprietary |

## Public Surface

| Symbol | File | Role |
|---|---|---|
| `MlModelsCommand` | `Commands/MlModelsCommand.php` | `ml:models` |
| `MlTrainCommand` | `Commands/MlTrainCommand.php` | `ml:train` |
| `MlEvaluateCommand` | `Commands/MlEvaluateCommand.php` | `ml:evaluate` |
| `MlPromoteCommand` | `Commands/MlPromoteCommand.php` | `ml:promote` |

## Inputs / Outputs / Neighbors

- **Reads from:** JSON rows files, the model store, and the shared ML service.
- **Writes to:** artifacts, aliases, and stdout tables.
- **Upstream callers:** `php artisan`, registered by `NvoosServiceProvider` when
  running in the console.
- **Downstream collaborators:** `../Application/Ml/MlService` in `nvoos/core`.
- **Events fired:** none.

## Conventions

- Commands return `Command::FAILURE` with a readable message on bad input.
- No row data is printed; only ids, metrics, and warnings.
- Command classes live one-per-file under `Commands/`; this folder is a
  namespace boundary only.

## Tests

```bash
cd lib/laravel-adapter
vendor/bin/phpunit --configuration phpunit.xml --filter MlCommandsTest
```

## Also Load

- [`Commands/README.md`](Commands/README.md) — command-by-command reference.
- [`../Jobs/README.md`](../Jobs/README.md) — queued training alternative.
- `docs/project/proposals/176-classical-ml-engine-implementation-plan.md` —
  E10 scope.
