# Laravel ML runtime (Proposal 176, v1.2.28)

The Laravel profile of the classical-ML engine. The engine itself is
`lib/core` (`Domain/Ml`, `Infrastructure/Ml`, `Application/Ml/MlService`);
this file covers the Laravel host surface only.

## What ships

| Surface | Path |
|---|---|
| Migrations | `lib/laravel-adapter/database/migrations/2026_12_02_100000_create_nvoos_ml_models_table.php`, `..._100001_create_nvoos_ml_aliases_table.php` |
| Store | `lib/laravel-adapter/src/Adapter/EloquentMlModelStore.php` (implements `ModelStoreInterface` + `ModelAliasResolverInterface`) |
| Tenant context | `lib/laravel-adapter/src/Adapter/MlTenantContext.php` |
| Queue job | `lib/laravel-adapter/src/Jobs/TrainMlModelJob.php` |
| Policy | `lib/laravel-adapter/src/Policies/MlModelPolicy.php` |
| Models | `lib/laravel-adapter/src/Models/NvoosMlModel.php`, `NvoosMlAlias.php` |
| Commands | `lib/laravel-adapter/src/Console/Commands/Ml{Models,Train,Evaluate,Promote}Command.php` |
| Bindings | `lib/laravel-adapter/src/ServiceProvider/NvoosServiceProvider.php` |
| Config | `lib/laravel-adapter/config/nvoos.php` (`oos.ml.tenant_id`, default `0`) |

`illuminate/console` is now a package requirement (the commands need it).

## Contracts

- `nvoos_ml_models` stores **immutable** artifact versions: checksummed JSON
  payload, content/training-data hashes, code version, model card,
  calibration, tenant id. Versions are never edited in place.
- `nvoos_ml_aliases` is unique on `(tenant_id, alias)`; promotion moves the
  alias, deletion of the current champion is refused.
- Every query filters by `MlTenantContext` (reads `oos.ml.tenant_id`).
  Aliases are unique **per tenant**, not globally.
- The store verifies the checksum on read and enforces the 8 MB ceiling
  (`ml_model_too_large`).

## Queue and policy

`TrainMlModelJob` carries a serialised `TrainingRequest`, runs
`MlService::train()` on the worker, one attempt, 10-minute ceiling.
`MlModelPolicy` gates view/promote/delete through `oos.ml.*` Gate abilities
with an `is_admin` fallback and is registered with `Gate::policy()`.

## Commands

```sh
php artisan ml:models
php artisan ml:train  --rows=rows.json --target=label --algorithm=random_forest
php artisan ml:evaluate <model-id>
php artisan ml:promote <model-id> --alias=champion
```

Commands read JSON rows files and resolve `MlService` from the container.

## Tests

- `lib/laravel-adapter/tests/{MlModelStoreTest,MlModelPolicyTest,MlCommandsTest,TrainMlModelJobTest,MlServiceBindingTest}.php`
- Full adapter suite baseline after the ML slice: **794 tests / 4,098 assertions** (2 pre-existing skips).
- Run: `vendor/bin/phpunit -c lib/laravel-adapter/phpunit.xml.dist` (or the package's `composer test`), inside `oos-laravel-app` with `MSYS_NO_PATHCONV=1`.

## Gotchas

- `oos.ml.tenant_id` defaults to `0`; a multi-estate install must set it per
  runtime or every tenant shares the default store.
- The WP and Laravel stores are separate physical stores. An artifact trained
  on WordPress is not visible to Laravel unless re-imported through
  `MlService`/the store — do not assume a shared model registry.
- A promotion without the gate is refused by the harness bridge
  (`wp_mcp_ai_ml_tool_scorer_require_admission` in WordPress); Laravel
  honours the same admission map through the store alias.
