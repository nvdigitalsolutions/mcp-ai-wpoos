# Laravel / Policies

## Purpose

Authorization policies for package-managed resources. `MlModelPolicy` gates
reading, promoting, and deleting stored ML artifacts through three named
abilities so a host application can map them to its own permission model.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `illuminate/auth`, `illuminate/database`, `nvoos/core` |
| **License** | Proprietary |

## Public Surface

| Symbol | File | Abilities |
|---|---|---|
| `MlModelPolicy` | `MlModelPolicy.php` | `viewAny`, `view`, `promote`, `delete` |

Abilities resolve as `oos.ml.view`, `oos.ml.promote`, and `oos.ml.delete` when
the acting user exposes `can()`. A user flagged `is_admin` is allowed every
ability as the single-tenant default. A null user is always denied.

## Inputs / Outputs / Neighbors

- **Reads from:** the acting user object (`can()` or `is_admin`) and the model
  row passed by the Gate.
- **Writes to:** nothing.
- **Upstream callers:** Laravel's Gate, registered in `NvoosServiceProvider`
  with `Gate::policy( NvoosMlModel::class, MlModelPolicy::class )`.
- **Downstream collaborators:** `Nvoos\Laravel\Models\NvoosMlModel`.
- **Events fired:** none.

## Conventions

- No database access in a policy; the ability decision is a pure check.
- Named abilities are namespaced with `oos.ml.` so they never collide with a
  host application's own policies.
- Deny by default: an unknown user shape with neither `can()` nor `is_admin`
  receives false.

## Tests

```bash
cd lib/laravel-adapter
vendor/bin/phpunit --configuration phpunit.xml --filter MlModelPolicyTest
```

Covers the admin fallback, a Gate-granted ability, a denied ability, and the
anonymous-user case.

## Also Load

- [`../Models/README.md`](../Models/README.md) — the model the policy guards.
- [`../ServiceProvider/README.md`](../ServiceProvider/README.md) — policy
  registration.
- `docs/project/proposals/176-classical-ml-engine-implementation-plan.md` —
  E10 scope.
