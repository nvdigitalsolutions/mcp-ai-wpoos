# Proposal 209 — Implementation Plan: Durable ACP Session Persistence and Transcript Projection

**Companion to:** [209-acp-durable-session-persistence-proposal.md](./209-acp-durable-session-persistence-proposal.md)
**Status:** ✅ Implemented on branch `feat/acp-durable-session-persistence` (stacked on PR #9015)
**Date:** 2026-12-15

## 1. Scope and sequencing

The work is split into four phases so each layer can be validated independently:

| Phase | Scope | Status |
|---|---|---|
| 1 | Shared `lib/core` projection contracts, decorator, reconciler, manager `user_id` | ✅ Complete |
| 2 | WordPress host: store schema v2, CCT projector, wiring, cron/CLI, privacy, tests, README | ✅ Complete |
| 3 | Laravel host: migration, database store, transcript projector, provider/config, commands/schedule, tests | ✅ Complete |
| 4 | Documentation, Proposal 208/209 docs, gates, commit/PR | ✅ Docs complete; commit/PR at handoff |

Branch/worktree strategy:

- Parent PR #9015 (`fix/acp-session-store-durability`) is **open** against
  `alpha-working` and contains the WordPress `mcp_ai_acp_sessions` table (schema
  v1) plus the standalone-matrix bootstrap guard (`6d4ea238fc`).
- This work is stacked on that branch in an isolated in-repo worktree
  `.wt-209` on `feat/acp-durable-session-persistence`.
- Push with an explicit refspec (never bare push):
  `git push origin feat/acp-durable-session-persistence:refs/heads/feat/acp-durable-session-persistence`.
- Open the PR against `fix/acp-session-store-durability` (or retarget to
  `alpha-working` after #9015 merges) and note the stacked parent in the PR body.
- Stage explicit paths only; do not `git add -A`.

## 2. Phase 1 — Shared core (`lib/core`)

### Files

- `lib/core/src/Domain/Contract/AcpProjectionStateInterface.php`
  - Constants `PENDING`, `SYNCED`, `FAILED`, `SKIPPED`.
  - `markProjectionState(string $sessionId, string $state, int $at): void`.
  - `listUnprojected(int $limit, bool $includeSkipped = false): array` returning
    `list<array{session_id: string, updated_at: int, projection_state: string}>`.
- `lib/core/src/Domain/Contract/AcpSessionProjectorInterface.php`
  - `project(array $session, array $history): string`.
  - `forget(string $sessionId, array $session = []): void`.
- `lib/core/src/Application/Acp/ProjectingAcpSessionStore.php`
  - Decorator implementing `AcpSessionStoreInterface` + `AcpProjectionStateInterface`.
  - Constructor `(AcpSessionStoreInterface $inner, ?AcpSessionProjectorInterface $projector = null, ?\Closure $onFailure = null)`.
  - Methods `inner()` / `projector()` for wiring tests.
  - `create`/`update`/`appendMessage` reload the written record and project.
  - `delete` snapshots the record, deletes the inner row, then calls `forget()`.
  - Maps projector return `skipped` to `SKIPPED`, everything else to `SYNCED`;
    throws → `FAILED` + content-free report; never throws to the caller.
  - Pass-through when no projector is configured.
- `lib/core/src/Application/Acp/AcpSessionProjectorReconciler.php`
  - Constructor rejects a store not implementing `AcpProjectionStateInterface`
    (`InvalidArgumentException`).
  - `reconcile(int $limit = 100, bool $includeSkipped = false, bool $dryRun = false): array{scanned,synced,skipped,failed,candidates?}`.
  - Processes candidates oldest-first, marks states, catches per-row errors,
    reports, and continues.
- `lib/core/src/Application/Acp/AcpSessionManager.php`
  - `create()` record includes `'user_id' => $principal->userId`.
- Test support:
  - `tests/Unit/Application/Acp/InMemoryAcpSessionStore.php` — implements
    `AcpProjectionStateInterface`, tracks `projectionStates`, implements
    `listUnprojected`.
  - `tests/Unit/Application/Acp/RecordingAcpSessionProjector.php`.
  - `tests/Unit/Application/Acp/NonProjectionAcpSessionStore.php`.
- Tests:
  - `tests/Unit/Application/Acp/ProjectingAcpSessionStoreTest.php`.
  - `tests/Unit/Application/Acp/AcpSessionProjectorReconcilerTest.php`.
  - `tests/Unit/Application/Acp/AcpSessionManagerTest.php` (user_id assertions,
    including token principal `userId = 0`).

### Gate

```bash
cd lib/core
php vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Application/Acp/
php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
```

Result: **83 tests, 352 assertions**, PHPStan **no errors**.

## 3. Phase 2 — WordPress host

### 3.1 Store (`includes/acp/class-wp-mcp-ai-acp-session-store.php`)

- Guard updated to require `AcpSessionStoreInterface` **and**
  `AcpProjectionStateInterface`; class implements both.
- `SCHEMA_VERSION = 2`; DDL adds:
  - `projection_state VARCHAR(16) NOT NULL DEFAULT 'pending'`
  - `projected_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0`
  - `KEY projection_state_updated (projection_state, updated_at)`
- `markProjectionState()` validates states and updates only `projection_state`
  and `projected_at`.
- `listUnprojected()` selects pending/failed (plus skipped when asked) within TTL,
  ordered by `updated_at ASC, session_id ASC`, limited.
- `normalize_record()` sets `user_id` (absint; derives from `wp:user:<id>` for
  legacy records).
- `persist()` writes `projection_state = pending`, `projected_at = 0` on every
  content write (create/update/append).

### 3.2 Projector (`includes/acp/class-wp-mcp-ai-acp-transcript-projector.php`, new)

- Implements `AcpSessionProjectorInterface` with injectable dependencies for
  tests: `storage_checker`, `handler_provider`, `existing_id_resolver`, `deleter`.
- Defaults use `WP_MCP_AI_JetEngine_CCT` and `WP_MCP_AI_Transcript_Repository`
  (`find_existing_session_id`, `delete_transcript`).
- `project()`:
  - returns `SKIPPED` for invalid session id (`^[A-Za-z0-9_-]{1,96}$`),
    `user_id <= 0`, unavailable CCT storage;
  - builds the allowlisted record (see Proposal §5.2), resolving an existing CCT
    row id to update in place;
  - throws `RuntimeException` with content-free messages when the handler is
    missing, throws, returns `WP_Error`, or returns `false`.
- `build_record()` is public for test assertions/filters.
- `canonical_messages()` keeps only user/assistant non-empty text using
  `AcpContentMapper::textFromMessageContent()` and `wp_check_invalid_utf8()`.
- `forget()` deletes projected CCT rows by session/user; no-op when not
  projectable or storage unavailable; throws on deleter `false`.

### 3.3 Wiring, cron and CLI

- `includes/acp/class-wp-mcp-ai-acp-session-manager.php`:
  - default store wrapped in `ProjectingAcpSessionStore` with the projector unless
    filter `wp_mcp_ai_acp_transcript_projection` is false;
  - `projection_reporter()` logs `ACP transcript projection failed` via
    `WP_MCP_AI_Logger::log_event('warning', ...)` with session id, operation and
    exception class;
  - `reconcile_projections($limit = 100, $include_skipped = false, $dry_run = false)`.
- `includes/class-wp-mcp-ai-rest.php`: conditionally requires the projector file
  before the session manager.
- `includes/bootstrap/loader.php`:
  - `wp_mcp_ai_acp_projection_reconcile` action lazily requires ACP files and runs
    `reconcile_projections(apply_filters('wp_mcp_ai_acp_projection_reconcile_batch', 100))`;
  - `init` (priority 45) schedules the hourly event when the schema option is
    installed and the event is not scheduled.
- `includes/bootstrap/activation.php`:
  - activation schedules hourly reconcile when the session table installs;
  - `wp_mcp_ai_deactivate_single_site()` clears the scheduled hook.
- `includes/cli/class-wp-mcp-ai-cli-acp-command.php` (new): self-registering
  `mcp-ai acp reconcile` with `--limit`, `--force`, `--dry-run`; capability check
  `manage_options`; dry-run lists candidates.
- `includes/class-wp-mcp-ai-cli-command.php`: requires the new command file when
  missing.

### 3.4 Privacy (`includes/class-wp-mcp-ai-privacy.php`)

- Chat transcript exporter appends ACP session items (`group_id
  wp-mcp-ai-acp-sessions`): session id, title, cwd, created/updated timestamps
  and conversation lines (content blocks reduced to text).
- Eraser (`erase_chat_transcripts`) deletes rows with principal
  `wp:user:<id>` and reports the count.
- Private helpers: `get_acp_session_exports`, `acp_message_text`,
  `delete_acp_sessions_for_user`, `get_acp_sessions_table` (defensive existence
  probe with `suppress_errors`).
- Privacy policy text mentions ACP session storage, export/erase and browser
  localStorage note remains.

### 3.5 WordPress tests

- `tests/acp/test-acp-session-store.php` (new): schema v2 columns/option; content
  writes reset state; state marking touches only state columns; invalid state
  ignored; `listUnprojected` ordering/filter/limit; expired exclusion; user_id
  derivation/preservation.
- `tests/acp/test-acp-transcript-projector.php` (new): record mapping,
  configured model, skips (id length, `user_id = 0`, unavailable storage),
  allowlist negatives, handler failure exceptions without secret text, forget
  delete/throw. Fake handler lives in
  `tests/helpers/class-wp-mcp-ai-test-acp-cct-handler.php`.
- `tests/acp/test-acp-session-manager.php` (edited): requires projector; tests
  default decorator wrapping and filter opt-out, user_id recording with
  best-effort projection, reconcile counts shape.

### 3.6 Documentation

- `includes/acp/README.md` updated with schema v2, projector class, filters,
  cron hook, CLI, conventions and test list. Keeps required `## Inputs /
  Outputs / Neighbors` sections.

### Gate

```bash
php -l <changed files>
php bin/check-folder-readmes.php --scope=all --strict      # 97 folders, 0 errors
bash bin/check-license-boundary.sh                        # passes
phpcs --standard=phpcs.xml.dist <changed files>            # no new errors/warnings
vendor/bin/phpunit tests/acp/test-acp-jsonrpc-dispatcher.php ... tests/acp/test-acp-transport-auth.php
```

Result: **60 tests, 248 assertions** across all nine `tests/acp` files; PHPCS
clean for changed files (only pre-existing privacy unused-parameter warnings
remain). Docker Desktop bind-mount discovery truncates large directories, so the
suite is invoked by explicit file paths.

## 4. Phase 3 — Laravel host

### 4.1 Migration

`lib/laravel-adapter/database/migrations/2026_12_15_100000_create_nvoos_acp_sessions_table.php`

- Anonymous guarded migration (`if (Schema::hasTable('nvoos_acp_sessions')) return;`).
- Columns: `session_id` string(64) PK, `principal_id` string(191) default `''`,
  `tenant_id` string(64) default `''`, `assistant_id` unsignedBigInteger default
  0, `cwd` text nullable, `title` text nullable, `record` longText, `history`
  longText, `created_at`/`updated_at` unsignedBigInteger default 0,
  `projection_state` string(16) default `pending`, `projected_at`
  unsignedBigInteger default 0.
- Indexes: tenant/principal/updated, tenant/updated,
  projection_state/updated (named per proposal §5.3).
- `down()` drops the table.

### 4.2 Store

`lib/laravel-adapter/src/Adapter/DatabaseAcpSessionStore.php`

- Implements `AcpSessionStoreInterface` + `AcpProjectionStateInterface`.
- Constructor `(int $sessionTtl = 2592000, ?Closure $tenant = null)`.
- Tenant closure invoked per query; writes pinned to current estate.
- `create`/`find`/`update`/`delete`/`listForPrincipal`/`appendMessage`/`getHistory`
  /`setCancel`/`isCancelled` mirror core semantics:
  - lazy expiry deletion on `find`, list excludes expired;
  - offset cursor paging ordered `updated_at DESC, session_id ASC` with `limit+1`
    probe; cwd exact filter; principal/tenant isolation;
  - 200-message history cap; updated_at stamped on append/update;
  - content writes reset `projection_state = pending`, `projected_at = 0`;
  - cancellation flag in cache `nvoos_acp_cancel_<id>` (1 hour), cleared on delete.
- `markProjectionState` validates states and updates only the two state columns
  within tenant scope; `listUnprojected` pending/failed (plus skipped) within TTL,
  oldest first.
- Record JSON stores `config`, `cancelled`, `user_id`, `messages` (empty);
  scalar columns authoritative on read; `user_id` derived from
  `laravel:user:<id>` or `wp:user:<id>` for legacy rows.

### 4.3 Projector

`lib/laravel-adapter/src/Adapter/TranscriptAcpSessionProjector.php`

- Implements `AcpSessionProjectorInterface`; constructor
  `(TranscriptStoreInterface $store, ?Closure $tenant = null)`.
- Validation: session id `^[A-Za-z0-9_-]{1,128}$`; workspace store availability
  (`isAvailable()`); estate mismatch against resolver when both non-empty.
- Canonical messages: user/assistant only, `AcpContentMapper` text extraction,
  non-empty trim, UTF-8 scrub (mbstring → iconv → ASCII fallback).
- Allowlisted metadata identical shape to WordPress (`source: acp` + `acp` block).
- Calls `TranscriptStoreInterface::save()` with `session_id`, `assistant_id`
  (string or null), `messages`, `metadata`; throws `RuntimeException` when
  `success` is not true.
- `forget()` lists by `session_id` (limit 200) and deletes each transcript;
  idempotent; unavailable store returns without throwing.

### 4.4 Provider and config

`lib/laravel-adapter/src/ServiceProvider/NvoosServiceProvider.php`

- Binds `DatabaseAcpSessionStore` with tenant closure
  `static fn (): string => TenantScope::current()`.
- Binds `TranscriptAcpSessionProjector` with `TranscriptStoreInterface` and the
  same tenant closure; binds `AcpSessionProjectorInterface` to it.
- Replaces the cache-only `AcpSessionStoreInterface` binding with selection:
  - `oos.acp.store=cache` or missing `nvoos_acp_sessions` table
    → `CacheAcpSessionStore`;
  - otherwise `DatabaseAcpSessionStore` wrapped in `ProjectingAcpSessionStore`
    unless `oos.acp.transcript_projection` is false;
  - failure reporter logs `ACP transcript projection failed` with session id,
    operation and exception class via `Log::warning`.

`lib/laravel-adapter/config/nvoos.php` (`acp`):

```php
'session_ttl'           => (int) env( 'NVOOS_ACP_SESSION_TTL', 2592000 ),
'permission_ttl'        => (int) env( 'NVOOS_ACP_PERMISSION_TTL', 180 ),
'store'                 => (string) env( 'NVOOS_ACP_STORE', 'database' ),
'transcript_projection' => filter_var( env( 'NVOOS_ACP_TRANSCRIPT_PROJECTION', 'true' ), FILTER_VALIDATE_BOOLEAN ),
'reconcile_batch'       => (int) env( 'NVOOS_ACP_RECONCILE_BATCH', 100 ),
```

### 4.5 App commands and scheduler

- `docker/laravel/app-skeleton/app/Console/Commands/ReconcileAcpProjections.php`
  - Signature `nvoos:reconcile-acp-projections {--limit=} {--force} {--dry-run}`.
  - Guards missing table (`warn`, success) and cache store (info, success).
  - Reads distinct `tenant_id` values unscoped, pins `TenantContext::runAs()`
    per estate, resolves store/projector inside the pinned context, runs
    `AcpSessionProjectorReconciler`, aggregates counts, lists candidates on
    dry-run, returns `FAILURE` if any row failed.
- `docker/laravel/app-skeleton/app/Console/Commands/PruneAcpSessions.php`
  - Signature `nvoos:prune-acp-sessions {--days=} {--dry-run}`.
  - Default days derived from `oos.acp.session_ttl` (ceil to days).
  - Unscoped delete `updated_at < cutoff`; dry-run counts only; guards missing
    table; transcripts are left intact.
- `docker/laravel/app-skeleton/bootstrap/app.php`
  - `nvoos:reconcile-acp-projections` every 15 minutes `withoutOverlapping()`;
  - `nvoos:prune-acp-sessions` daily at 03:40 `withoutOverlapping()`.

### 4.6 Laravel tests

Adapter (`lib/laravel-adapter/tests/`):

- `DatabaseAcpSessionStoreTest.php` — round trip, update/append state reset,
  paging/cwd filter, principal/tenant isolation, lazy expiry, delete + cancel,
  projection state ordering/filter, tenant resolver write pinning/read isolation.
- `TranscriptAcpSessionProjectorTest.php` — mapping/metadata, idempotent upsert,
  skips (bad ids, unavailable store, tenant mismatch), allowlist negatives,
  invalid UTF-8 scrub/role filtering, store rejection throws, idempotent forget.
- `AcpDispatcherWiringTest.php` — updated: `RefreshDatabase`; default store is
  `ProjectingAcpSessionStore` wrapping `DatabaseAcpSessionStore`; projector
  resolves; cache fallback config; projection-off config.

App (`docker/laravel/app-skeleton/tests/`):

- `AcpPersistenceTest.php` — cache-flush reload + replay, transcript index/show,
  session delete removes transcript row, allowlist metadata, estate isolation,
  reconcile dry-run/run/`--force`, cache-store no-op, prune across estates.

### Gate

```bash
# Adapter (host PHPUnit with installed vendor; local bootstrap prepends .wt-209 paths)
php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --bootstrap tests/bootstrap-local.php

# App (Docker container built from docker/laravel/Dockerfile; mount .wt-209 skeleton and repo)
docker run --rm --entrypoint php -w /app ... oos-laravel-app \
  vendor/bin/phpunit --configuration phpunit.xml \
  tests/Feature/AcpPersistenceTest.php tests/Feature/AcpTest.php \
  tests/Feature/AcpPromptStreamTest.php tests/Feature/AcpSettingsTest.php \
  tests/Feature/AdminTranscriptsTest.php tests/Feature/CoreOperationsTest.php
```

Result:

- Adapter full suite: **888 tests, 4,640 assertions, 2 skipped**.
- App ACP/persistence/transcript/core suite: **43 tests, 293 assertions**
  (`AcpPersistenceTest` 6/55 + existing five files 37/238).

## 5. Phase 4 — Documentation and release checklist

### Docs updated

- `docs/features/acp-server.md` — schema v2, Laravel durable store, projection
  section, reconciliation commands/cron, troubleshooting row.
- `docs/project/ACP_INTEGRATION.md` — security/storage paragraph for both hosts
  and projection read model.
- `docs/developer/acp-bridge-contract.md` — new "Session storage and transcript
  projection" section.
- `lib/laravel-adapter/README.md` — adapter table rows, config keys, commands.
- `includes/acp/README.md` — public surface, inputs/outputs/neighbors, events,
  conventions, tests.
- `docs/project/proposals/README.md` — Proposal 209 entry.
- Proposal 209 docs (this set): proposal, research, implementation plan.

### Release checklist

1. Verify branch and worktree:
   `git -C .wt-209 branch --show-current` → `feat/acp-durable-session-persistence`.
2. Remove any local-only test bootstrap (`lib/laravel-adapter/tests/bootstrap-local.php`)
   before staging.
3. Stage explicit paths only (no `git add -A`):
   - `lib/core/src/...` (contracts, ProjectingAcpSessionStore, reconciler,
     AcpSessionManager)
   - `lib/core/tests/Unit/Application/Acp/...`
   - `includes/acp/README.md`, `includes/acp/class-wp-mcp-ai-acp-session-*.php`,
     `includes/acp/class-wp-mcp-ai-acp-transcript-projector.php`
   - `includes/bootstrap/activation.php`, `includes/bootstrap/loader.php`
   - `includes/class-wp-mcp-ai-cli-command.php`,
     `includes/cli/class-wp-mcp-ai-cli-acp-command.php`
   - `includes/class-wp-mcp-ai-privacy.php`, `includes/class-wp-mcp-ai-rest.php`
   - `tests/acp/test-acp-session-store.php`,
     `tests/acp/test-acp-transcript-projector.php`,
     `tests/acp/test-acp-session-manager.php`,
     `tests/helpers/class-wp-mcp-ai-test-acp-cct-handler.php`
   - Laravel: migration, `DatabaseAcpSessionStore.php`,
     `TranscriptAcpSessionProjector.php`, provider, config, commands,
     `bootstrap/app.php`, adapter tests, app `AcpPersistenceTest.php`
   - docs listed above + proposal 209 docs + README entry.
4. Commit message (imperative, ≤50 char subject), e.g.
   `Persist ACP sessions durably and project transcripts`.
5. Push explicit refspec:
   `git push origin feat/acp-durable-session-persistence:refs/heads/feat/acp-durable-session-persistence`.
6. Open PR against `fix/acp-session-store-durability` (parent #9015), noting the
   stack; if #9015 has merged, retarget `alpha-working` and rebase/resolve as
   needed. Include validation counts in the PR body (no backticks needed in the
   `--body` argument if using file).
7. Do not merge; owner/CI merge.

### Rollback

- WordPress: deactivating the plugin clears the reconcile cron; dropping schema v2
  columns is not required to roll back code — old code ignores extra columns, and
  `dbDelta` on the prior version leaves them in place. To fully revert: remove
  `projection_state`/`projected_at` and the index after backup.
- Laravel: set `oos.acp.store=cache` to revert to cache-only behavior
  immediately (no migration rollback needed), or run the migration's `down()` to
  drop `nvoos_acp_sessions` after backup. Projected rows remain in
  `nvoos_transcripts` unless explicitly deleted.

## 6. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Projection fails silently and conversation missing from console | `projection_state = failed`, content-free log, reconciler + CLI/artisan command with `--dry-run` |
| JetEngine CCT unavailable during write | Row recorded as `skipped`; `--force` retries after JetEngine activates |
| Secret in `config` reaches transcript | Allowlist-only metadata builder; negative tests on both hosts |
| Cross-estate leak on Laravel | Tenant closure on store/projector; store forces estate on writes; reconciler pins tenant per estate; tenant mismatch skip + tests |
| Token-only WordPress sessions projected to unowned rows | Skip when `user_id <= 0`; state `skipped` |
| Migration collisions on drifted databases | Guarded Laravel migration; `dbDelta` for WordPress schema v2 |
| Reconciler updates race with an active turn | State updates touch only `projection_state`/`projected_at`; content write resets state to `pending` |
| Long-running Octane worker pins wrong estate | Tenant closures invoked per query; `TenantScope::resolveUsing` resolves host `TenantContext::current()` |
| Reconcile command fails on cache-store installs | Explicit cache-store no-op path |
| Standalone Content Graph matrix breaks | Parent PR guard on `WP_MCP_AI_PATH`; no changes to standalone ACP copies |

## 7. Validation evidence summary

| Suite | Result |
|---|---|
| `lib/core` ACP unit tests | 83 tests / 352 assertions |
| `lib/core` PHPStan | no errors |
| WordPress `tests/acp/*` | 60 tests / 248 assertions |
| Folder README gate (`--scope=all --strict`) | 97 folders, 0 errors |
| License boundary check | intact |
| PHPCS changed plugin files | 0 new errors; only pre-existing privacy unused-parameter warnings |
| Laravel adapter full suite | 888 tests / 4,640 assertions (2 skipped) |
| Laravel app ACP/transcript/core feature tests | 43 tests / 293 assertions |

## 8. Follow-up backlog

- Optional console indication that a transcript originated from ACP
  (`metadata.source = acp` already available).
- Backfill tooling for pre-209 Laravel cache sessions if a deployment can still
  read old cache keys before they expire.
- Consider per-message projection only if a transcript surface needs streaming
  turn granularity beyond capped history.
- Add `AcpSessionManager::create` user_id assertions to any Pro/CG mirror of core
  ACP tests when those copies are next synced.
