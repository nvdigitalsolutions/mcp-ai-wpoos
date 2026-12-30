# Laravel Adapters for oOS Core

![nvoos/laravel-adapter](assets/banner.svg)

## Purpose

Concrete implementations of the domain interfaces from `nvoos/core`, backed by Laravel framework services. Each adapter wraps one Laravel subsystem behind the framework-agnostic contract — same pattern as `nvoos/wordpress-adapter`, different backing APIs.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |

## Public Surface

| Adapter | Implements | Laravel APIs Wrapped |
|---|---|---|
| `ErrorFactory` | `ErrorFactoryInterface` | Custom exceptions via `abort()` / domain exceptions |
| `CacheStore` | `CacheStoreInterface` (extends PSR-6) | `Cache` facade (Redis/memcached/file/database) |
| `SettingsStore` | `SettingsStoreInterface` | `config()` helper + DB-backed settings table |
| `EventDispatcher` | `EventDispatcherInterface` (extends PSR-14) | `Event` facade + custom FilterBus |
| `FileStore` | `FileStoreInterface` | `Storage` facade (Flysystem — local/S3/GCS) |
| `QueueClient` | `QueueClientInterface` | `Queue` facade + `Bus` (Redis/SQS/database/sync) |
| `AuthProvider` | `AuthProviderInterface` | `Auth` facade + Sanctum tokens + Gates |
| `ContentStore` | `ContentStoreInterface` | Eloquent models + query scopes |
| `DatabaseAcpSessionStore` / `CacheAcpSessionStore` | `AcpSessionStoreInterface` (+ `AcpProjectionStateInterface` for the database store) | `nvoos_acp_sessions` table with cache fallback; 30-day TTL and lazy expiry |
| `TranscriptAcpSessionProjector` | `AcpSessionProjectorInterface` | Projects allowlisted ACP session rows into `nvoos_transcripts` (best effort) |

## Conventions

- One adapter per file, one Laravel subsystem per adapter.
- Adapter methods are thin wrappers — one framework call per method.
- All adapters use constructor injection; no static facade calls in constructors.
- Adapters do not contain business logic — they translate between domain types and framework types.
- `declare(strict_types=1)` in every file; PHP 8.2+ features used throughout.

## Installation

`nvoos/laravel-adapter` is **commercial software** and is not published on
Packagist. It is distributed to licensed customers together with the
`nvoos/database-kernel` package. See [`LICENSE.txt`](LICENSE.txt) or contact
licensing@nvdigitalsolutions.com for access.

Once the package is available in your Composer repository:

```bash
composer require nvoos/laravel-adapter
```

The package auto-discovers its service provider via Laravel's package discovery.

## Configuration

Publish the config file for customization:

```bash
php artisan vendor:publish --tag=oos-config
```

```php
// config/nvoos.php
return [
    'content_model'     => \App\Models\Post::class,
    'cache_store'       => env('NVOOS_CACHE_STORE', 'redis'),
    'queue_connection'  => env('NVOOS_QUEUE_CONNECTION', 'redis'),
    'storage_disk'      => env('NVOOS_STORAGE_DISK', 'public'),
    'settings_table'    => 'nvoos_settings',
    // ACP sessions are durable in `nvoos_acp_sessions`; `cache` keeps the old
    // cache-only store as an explicit fallback.
    'acp'               => [
        'store'                 => env('NVOOS_ACP_STORE', 'database'),
        'transcript_projection' => filter_var(env('NVOOS_ACP_TRANSCRIPT_PROJECTION', 'true'), FILTER_VALIDATE_BOOLEAN),
    ],
];
```

When the `nvoos_acp_sessions` table is absent (an install that has not migrated
yet) the provider falls back to `CacheAcpSessionStore` rather than failing the
ACP turn. `php artisan nvoos:reconcile-acp-projections` retries pending/failed
transcript projections (`--force` also retries skipped rows) and
`php artisan nvoos:prune-acp-sessions` enforces retention.

## Testing

```bash
vendor/bin/phpunit tests/
```

Tests use Orchestra Testbench to boot a minimal Laravel application with the adapter bindings.

## Also Load

- [`lib/core/src/Domain/Contract/`](../core/src/Domain/Contract/) — the interfaces these implement
- [`lib/core/src/Domain/Entity/`](../core/src/Domain/Entity/) — value objects returned by these adapters
- [`lib/wordpress-adapter/src/Adapter/`](../wordpress-adapter/src/Adapter/) — sibling WordPress implementations for reference

## License

Proprietary — Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
See [`LICENSE.txt`](LICENSE.txt). The package consumes the MIT-licensed
`nvoos/core` package; that dependency remains MIT.
