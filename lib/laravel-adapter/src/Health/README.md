# Laravel Health Report

## Purpose

The package host's own health probes: whether the manifest's tools actually
registered and whether a default model is configured.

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
| `PackageHealthReport` | Reports the two probes this host can answer truthfully; the application replaces the binding in `AppServiceProvider` to add its own |

## Inputs / Outputs / Neighbors

- **Reads from:** registry state (which tools registered) and the configured default model.
- **Writes to:** nothing; the report is returned to the caller.
- **Upstream callers:** the `get_site_health` tool, through `HealthReportInterface`.
- **Downstream collaborators:** `../Tool/README.md` (registration results) and the core health contract.

## Conventions

- Report a probe only when this host can actually run it: fewer true probes beat a fabricated complete set.
- The application owns host-specific probes and overrides the binding; this class does not guess them.
- A skipped tool is reported with its reason, not silently omitted.
- No I/O and no caching — health is read when asked.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../Tool/README.md`](../Tool/README.md) — registration and skipped reasons
- [`../../../core/src/Domain/Contract/HealthReportInterface.php`](../../../core/src/Domain/Contract/HealthReportInterface.php)
- [`../../../../docs/project/plans/090-laravel-adapter-spike-report.md`](../../../../docs/project/plans/090-laravel-adapter-spike-report.md) — the P1 health evidence
