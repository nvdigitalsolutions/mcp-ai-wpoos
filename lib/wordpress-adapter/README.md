# WordPress Adapter for oOS Core

![nvoos/wordpress-adapter](assets/banner.svg)

## Purpose

Concrete implementations of the domain interfaces from `nvoos/core`, backed by WordPress APIs. Each adapter wraps one WordPress subsystem behind a framework-agnostic contract — same pattern as `nvoos/laravel-adapter` and `nvoos/craft-adapter`, using WordPress's procedural API layer.

All domain contracts are fully domain-owned — none extend PSR or Symfony interfaces.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/wordpress-adapter` Composer package (`type: wordpress-plugin`) |
| **PHP target** | 8.2+ |
| **License** | GPL-3.0-or-later |
| **Dependencies** | `nvoos/core ^1.0`, WordPress core |

## Public Surface

| Adapter | Implements | WordPress APIs Wrapped |
|---|---|---|
| `ErrorFactory` | `ErrorFactoryInterface` | `WP_Error` |
| `CacheStore` | `CacheStoreInterface` (domain-owned) | `get_transient` / `set_transient`, `wp_cache_*` |
| `SettingsStore` | `SettingsStoreInterface` | `get_option` / `update_option` |
| `EventDispatcher` | `EventDispatcherInterface` (domain-owned) | `do_action` / `apply_filters` |
| `HttpClient` | `HttpClientInterface` (domain-owned) | `wp_remote_request` |
| `FileStore` | `FileStoreInterface` | `wp_insert_attachment`, `get_attached_file`, `wp_generate_attachment_metadata` |
| `QueueClient` | `QueueClientInterface` | Action Scheduler (primary), WP-Cron (fallback) |
| `AuthProvider` | `AuthProviderInterface` | `get_current_user_id`, `user_can`, `wp_verify_nonce` |
| `ContentStore` | `ContentStoreInterface` | `get_post`, `wp_insert_post`, `WP_Query`, `get_post_meta`, `wp_get_post_terms` |
| `ImageProcessing` | `ImageProcessingInterface` | `wp_get_image_editor` (GD/Imagick) |
| `MemoryStore` | `MemoryStoreInterface` | WordPress options, transients |
| `TranscriptStore` | `TranscriptStoreInterface` | WordPress options + JetEngine CCT |
| `AgentOrchestration` | `AgentOrchestrationInterface` | Agent team/workflow APIs |
| `EmailService` | `EmailServiceInterface` | `wp_mail` |
| `ProfessionRepository` | `ProfessionRepositoryInterface` | Profession CPT data |
| `ChatService` | `ChatServiceInterface` | `WP_MCP_AI_Chat_Service` (legacy wrapper) |
| `ToolLoadBalancer` | `ToolLoadBalancerInterface` | `WP_MCP_AI_Tool_Load_Balancer` (legacy wrapper) |
| `ToolAsyncExecutor` | `ToolAsyncExecutorInterface` | `WP_MCP_AI_Tool_Async_Executor` (legacy wrapper) |
| **SchemaStore** | `SchemaStoreInterface` | `get_post_type_object`, `get_taxonomy` |
| **MlModelStore** | `ModelStoreInterface` | `wp_insert_post`, `get_post`, `update_post_meta`, `get_option`, `update_option`, `wp_delete_post` |

## Conventions

- One adapter per file, one WordPress subsystem per adapter.
- Adapter methods are thin wrappers — one WP function call per method.
- All WordPress function calls are prefixed with `\` (global namespace).
- Adapters do not contain business logic — they translate between domain types and WordPress types.
- PHP 8.2+ features are permitted; `declare(strict_types=1)` in every file.

## Installation

```bash
composer require nvoos/wordpress-adapter
```

The package autoloads via PSR-4 from `src/` (namespace `Nvoos\WordPress\`). No service provider needed — WordPress plugins wire adapters manually in their bootstrap.

## Configuration

Adapters are instantiated directly by the consuming plugin's bootstrap file. See [`includes/bootstrap/oos-bridge.php`](../../includes/bootstrap/oos-bridge.php) for the canonical wiring example used in this monorepo.

## Testing

The package has no local suite; the adapter contract tests live in the plugin
suite and run from the repository root:

```bash
vendor/bin/phpunit tests/test-wp-options-store.php
vendor/bin/phpunit tests/test-wp-http-client.php
```

They require a WordPress test environment (WP-Core test suite + PHPUnit Polyfills).

## Also Load

- [`lib/core/src/Domain/Contract/`](../core/src/Domain/Contract/) — the interfaces these implement
- [`lib/core/src/Domain/Entity/`](../core/src/Domain/Entity/) — value objects returned by these adapters
- [`lib/core/src/Domain/Error/`](../core/src/Domain/Error/) — typed domain exceptions these throw
- [`lib/wordpress-adapter/src/Adapter/README.md`](src/Adapter/README.md) — per-adapter details and neighbor map
- [`includes/bootstrap/oos-bridge.php`](../../includes/bootstrap/oos-bridge.php) — DI wiring that instantiates these adapters

> **Monorepo sync:** This directory is synced to `nvdigitalsolutions/nvoos-wordpress-adapter` via `.github/workflows/sync-nvoos-wordpress-adapter.yml` on push to `main` or `alpha-working`.
