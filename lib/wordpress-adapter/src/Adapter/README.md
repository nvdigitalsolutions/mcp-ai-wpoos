# WordPress Adapters

## Purpose

Concrete implementations of the domain interfaces from `nvoos/core`, backed by WordPress APIs. Each adapter wraps one WordPress subsystem behind a framework-agnostic contract.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/wordpress-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, WordPress core |

## Public Surface

| Adapter | Implements | WordPress APIs Wrapped |
|---|---|---|
| `ErrorFactory` | `ErrorFactoryInterface` | `WP_Error` |
| `ContentStore` | `ContentStoreInterface` | `get_post`, `wp_insert_post`, `WP_Query`, `get_post_meta`, `wp_get_post_terms` |
| `AuthProvider` | `AuthProviderInterface` | `get_current_user_id`, `user_can`, `wp_verify_nonce`, `wp_check_password` |
| `SettingsStore` | `SettingsStoreInterface` | `get_option`/`update_option` with 13-provider key maps |
| `FileStore` | `FileStoreInterface` | `wp_insert_attachment`, `get_attached_file`, `wp_generate_attachment_metadata` |
| `CacheStore` | `CacheStoreInterface` | `get_transient`/`set_transient`, `wp_cache_*` (full PSR-6) |
| `QueueClient` | `QueueClientInterface` | Action Scheduler (primary), WP-Cron (fallback) |
| `EventDispatcher` | `EventDispatcherInterface` | `do_action`/`apply_filters` with PSR-14 bridge |
| `MlModelStore` | `ModelStoreInterface`, `ModelAliasResolverInterface` | Private `wp_mcp_ai_ml_model` CPT, post meta, aliases option |
| `MlPayloadStore` | internal | `$wpdb` table for 256 KB–8 MB artifacts; rejects >8 MB |
| `MlArtifactCache` | `ModelStoreInterface` | Request-scoped memoisation over a model store |
| `MlMetricSink` | `MetricSinkInterface` | `WP_MCP_AI_Metric_Event_Store::insert_batch` |
| `MlJobDispatcher` | queue handler | `nvoos.ml.train` action + `WP_MCP_AI_Job_Store` |
| `AssistantDirectory` | `AssistantDirectoryInterface` | `get_post`, `get_posts`, `WP_MCP_AI_Assistant_CPT::get_assistant_configuration` |

## Inputs / Outputs / Neighbors

- **Reads from:** WordPress options, transients, posts, metadata, terms, users, and Action Scheduler state.
- **Writes to:** posts, options, transients, attachments, mail, and queued actions — the adapter is the only layer allowed to touch these.
- **Upstream callers:** `includes/bootstrap/oos-bridge.php` wires these into the core engine.
- **Downstream collaborators:** `nvoos/core` domain contracts only; no adapter calls another adapter.

## Conventions

- One adapter per file, one WordPress subsystem per adapter.
- Adapter methods are thin wrappers — one WP function call per method.
- All WordPress function calls are prefixed with `\` (global namespace).
- Adapters do not contain business logic — they translate between domain types and WordPress types.

## Tests

The package has no local suite; the adapter contract tests live in the plugin
suite and run from the repository root:

```bash
vendor/bin/phpunit tests/test-wp-options-store.php
vendor/bin/phpunit tests/test-wp-http-client.php
```

## Also Load

- [`lib/core/src/Domain/Contract/`](../../../core/src/Domain/Contract/) — the interfaces these implement
- [`lib/core/src/Domain/Entity/`](../../../core/src/Domain/Entity/) — value objects returned by these adapters
- [`includes/bootstrap/oos-bridge.php`](../../../../includes/bootstrap/oos-bridge.php) — DI wiring that instantiates these adapters

> **Monorepo sync:** This directory is synced to `nvdigitalsolutions/nvoos-wordpress-adapter` via `.github/workflows/sync-nvoos-wordpress-adapter.yml` on push to `main` or `alpha-working`.

