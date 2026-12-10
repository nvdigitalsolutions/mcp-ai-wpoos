# Laravel Tenant Scope Seam

## Purpose

Gives the package's models one request-scoped estate without letting them read
the host application, so a row written in Laravel lands in the same tenant the
request belongs to.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/support` |
| **Loaded by** | `Nvoos\Laravel\ServiceProvider`; the host registers a resolver at boot |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `TenantScope::resolveUsing( ?callable $resolver )` | Registers the host resolver; `null` restores the single-estate default (tests do this). |
| `TenantScope::current(): string` | The estate the current operation belongs to, `default` when no resolver is registered or the resolver answers with an empty string. |

## Inputs / Outputs / Neighbors

- **Reads from:** the resolver the host registers at boot — in the monolith that is `\App\Support\TenantContext::current()`, wired in `ServiceProvider\NvoosServiceProvider` only when the class exists.
- **Writes to:** nothing. This class holds one static callable and no state of its own.
- **Upstream callers:** `Models\Concerns\BelongsToTenant` — the global scope reads `current()` on every query and the `creating` hook stamps `tenant_id` with it.
- **Downstream collaborators:** the host's `TenantContext` (in `docker/laravel/app-skeleton`), which owns the request lifecycle and the reset behaviour.
- **Events fired / listened to:** none.

## Conventions

- The resolver is a **callable, invoked per query** — never a stored string. A long-lived Octane worker must ask the host again for each request instead of pinning the first estate it saw.
- No resolver means `default`, which is correct single-estate behaviour; a package booted under Testbench has no host and must still be usable.
- An empty answer from the resolver also normalises to `default`; a model that stamps `''` would defeat the global scope silently.
- The seam exists because package models cannot reference the host's `TenantContext` directly — the package ships and tests without a host application.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`. The tenancy assertions live with the models'
feature tests in the host application; the package suite covers the
`default`-when-unset path.

## Also Load

- [`../Adapter/README.md`](../Adapter/README.md) — the stores that consume the scope
- [`../Models/README.md`](../Models/README.md)
- [`../ServiceProvider/README.md`](../ServiceProvider/README.md)
- [`../../../core/src/Domain/Contract/README.md`](../../../core/src/Domain/Contract/README.md)
