# Proposal 209 — Durable ACP Session Persistence and Transcript Projection

**Status:** ✅ Implemented (2026-12-15)
**Supersedes:** the cache-only session half of Proposal 208 (ACP Registry Agent & Dual-Host ACP Support)
**Stacked on:** PR #9015 (`fix/acp-session-store-durability`, WordPress `mcp_ai_acp_sessions` table)
**Research:** [209-acp-durable-session-persistence-research.md](./209-acp-durable-session-persistence-research.md)
**Implementation plan:** [209-acp-durable-session-persistence-implementation-plan.md](./209-acp-durable-session-persistence-implementation-plan.md)

## 1. Problem statement

Users returning to a previous ACP conversation from an editor saw:

```text
Resource not found: {
  "sessionId": "sess_a7d845fd10a3cdb96342cff74432834b"
}
```

`session/load` answered JSON-RPC `-32002` for a session the user had just used.
Two distinct defects produced the same symptom:

1. **Durability.** On the WordPress host, sessions and message history lived in
   transients (`acp_sess_*`, `acp_hist_*`). With an external object cache
   (Redis), a cache flush — Breeze purge, plugin update, Redis eviction, deploy —
   deleted every session. The Laravel host used `CacheAcpSessionStore` over the
   same kind of volatile cache, so `php artisan cache:clear` or Redis eviction
   had the same effect. Transient storage is appropriate for one-request
   handshakes, not for conversations users expect to resume.
2. **Visibility.** Even while a session was alive, it existed only in the ACP
   store. The console's conversation list reads `ai_chat_transcripts`
   (WordPress JetEngine CCT) or `nvoos_transcripts` (Laravel), so previous ACP
   conversations were invisible outside the ACP client.

## 2. Goals and non-goals

### Goals

- Persist ACP session metadata and message history durably on **both** hosts:
  - WordPress: the existing `{prefix}mcp_ai_acp_sessions` table (schema v2).
  - Laravel: a new `nvoos_acp_sessions` table behind
    `DatabaseAcpSessionStore`.
- Keep `session/new`, `session/load`, `session/list`, `session/delete`,
  `session/resume`, `session/close` and `session/cancel` behavior and wire
  shapes unchanged.
- Project each ACP conversation into the host's existing transcript surface as a
  best-effort, idempotent, one-way read model:
  - WordPress: one `ai_chat_transcripts` JetEngine CCT row per ACP session.
  - Laravel: one `nvoos_transcripts` row per ACP session in the same estate.
- Recover from projection failures with an explicit projection state and
  reconciliation (scheduled + operator command) instead of silently losing rows.
- Keep conversation data and secrets out of logs and out of the projection unless
  explicitly allowlisted.
- Cover privacy obligations on WordPress (export and erase ACP sessions).

### Non-goals

- No new ACP protocol methods, no bridge contract version bump.
- No UI badge or new console page for ACP sessions; existing transcript surfaces
  are the read model.
- No per-message child table; message history stays the capped JSON list already
  used by `session/load` replay.
- No change to the standalone Content Graph matrix copy of ACP.
- No attempt to make Redis durable for ACP sessions (Redis persistence is an
  operational concern, not a conversation store).

## 3. Decision summary

| ID | Decision | Rationale |
|---|---|---|
| D-1 | **Two planes:** primary session store + derived transcript read model. | `session/load` must never depend on a read model. Projection can be rebuilt. |
| D-2 | WordPress primary store is `{prefix}mcp_ai_acp_sessions` (schema v2), not the CCT. | The CCT is a conversation surface with different schema, lifecycle and optional dependency (JetEngine). |
| D-3 | Projection is **best-effort**; a projector failure never fails an ACP turn. | Chat continuity outranks console visibility. |
| D-4 | Projection metadata is **allowlisted** (`source: acp` + `acp` block only). | Data minimization; `config` carries permission decisions and potentially secrets. |
| D-5 | WordPress skips sessions with `user_id = 0` (token-only principals). | The CCT conversation list is user-owned; a token-only principal has no WordPress user list to appear in. |
| D-6 | Laravel keeps the cache store as a fallback when the table is missing or `oos.acp.store=cache`. | Unmigrated installs keep working; downgrade path is explicit. |
| D-7 | 30-day ACP TTL on both hosts; expiry leaves projected transcripts in place. | Matches the existing WordPress retention; transcripts are conversation history with their own retention. |
| D-8 | `session/delete` deletes both the primary session and the projected transcript. | A deleted conversation should not remain visible in the console. |
| D-9 | Projection state lives on the primary row (`projection_state`, `projected_at`). | Reconciliation needs a durable "what still needs work" query without scanning transcripts. |
| D-10 | Content writes reset projection state to `pending`; state markers update only the two state columns. | Prevents a reconcile pass from clobbering concurrent content writes. |
| D-11 | Projection is upsert-by-session-key (one row per session), idempotent. | Re-projection after a retry must not duplicate transcript rows. |
| D-12 | System/tool/other roles are dropped from projected messages; only non-empty user/assistant text is kept. | Conversation surfaces display user/assistant turns; system prompts must never leak. |
| D-13 | Token-only principals on Laravel are projected (not skipped) within their estate. | Laravel transcripts are estate/assistant scoped, not user-owned; the principal still has a conversation visible to the console. |
| D-14 | Deleting a session is idempotent; `forget()` tolerates an absent projection. | Matches ACP delete semantics and retry safety. |
| D-15 | No message child table; history remains a capped JSON array (200 entries). | Simplicity and parity with existing `session/load` replay; revisit only if replay volume grows. |
| D-16 | WordPress privacy export/erase includes ACP session rows (by principal). | ACP sessions contain user conversation content. |

## 4. Architecture

### 4.1 Shared core (`lib/core`)

New framework-agnostic seams under `Nvoos\Core\Application\Acp` and
`Nvoos\Core\Domain\Contract`:

| Element | Contract / role |
|---|---|
| `AcpProjectionStateInterface` | Constants `PENDING`, `SYNCED`, `FAILED`, `SKIPPED`; `markProjectionState(sessionId, state, at)`; `listUnprojected(limit, includeSkipped)` (oldest first). |
| `AcpSessionProjectorInterface` | `project(session, history): string` (`synced` or `skipped`) and `forget(sessionId, session)`. |
| `ProjectingAcpSessionStore` | Decorator over `AcpSessionStoreInterface` implementing both contracts. Projects after create/update/appendMessage; snapshots and forgets on delete; marks `synced`/`skipped`/`failed`; swallows and reports failures with content-free fields. Pure pass-through when no projector is configured. |
| `AcpSessionProjectorReconciler` | Takes a projecting store and projector; processes `listUnprojected()` in a bounded batch; supports `--dry-run`; marks states; returns `scanned/synced/skipped/failed` counts (plus `candidates` on dry-run). |

`AcpSessionManager::create()` now records `user_id` from `AcpPrincipal::$userId`
so both host stores can decide whether a CCT projection is possible.

### 4.2 WordPress host (`includes/acp`, `includes/cli`, privacy)

| Element | Role |
|---|---|
| `WP_MCP_AI_ACP_Session_Store` | Schema v2: adds `projection_state VARCHAR(16) NOT NULL DEFAULT 'pending'`, `projected_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0`, index `projection_state_updated (projection_state, updated_at)`. Implements `AcpProjectionStateInterface`. Normalizes `user_id` (derives from `wp:user:<id>` principal for legacy rows). Every content write resets state to `pending`/`0`. |
| `WP_MCP_AI_ACP_Transcript_Projector` | Upserts one JetEngine CCT `ai_chat_transcripts` row (`session_key = session_id`, `cct_author_id = user_id`) with `request_payload.messages`, `response_payload {source: acp}`, and allowlisted metadata. Skips invalid ids, `user_id = 0`, unavailable CCT storage. Throws content-free `RuntimeException` on handler failure so the decorator marks `failed`. `forget()` deletes the projected row. |
| `WP_MCP_AI_ACP_Session_Manager` | Wraps the default store in `ProjectingAcpSessionStore` unless filter `wp_mcp_ai_acp_transcript_projection` is false. Exposes `projection_reporter()` (logs `ACP transcript projection failed` with session id, operation, exception class) and `reconcile_projections()`. |
| Bootstrap / activation | Schedules hourly `wp_mcp_ai_acp_projection_reconcile` cron when the session schema is installed; clears the schedule on deactivation. Batch size filter `wp_mcp_ai_acp_projection_reconcile_batch` (default 100). |
| `WP_MCP_AI_CLI_ACP_Command` | `wp mcp-ai acp reconcile [--limit=<n>] [--force] [--dry-run]`. `--force` also retries `skipped` rows (e.g. after activating JetEngine). |
| `WP_MCP_AI_Privacy` | Exports `wp-mcp-ai-acp-sessions` items (session id, title, cwd, timestamps, conversation text) and erases ACP rows owned by `wp:user:<id>`; privacy policy text updated. |

### 4.3 Laravel host (`lib/laravel-adapter`, `docker/laravel/app-skeleton`)

| Element | Role |
|---|---|
| Migration `2026_12_15_100000_create_nvoos_acp_sessions_table.php` | Guarded (`Schema::hasTable`) table with scalar columns, `record`/`history` JSON documents, `projection_state`/`projected_at`, and three composite indexes (tenant/principal/updated, tenant/updated, projection_state/updated). |
| `DatabaseAcpSessionStore` | Implements `AcpSessionStoreInterface` + `AcpProjectionStateInterface`. Tenant closure invoked per query (`TenantScope::current()` via provider); writes pinned to current estate; lazy expiry deletion; offset cursor paging (`updated_at DESC, session_id ASC`), cwd filter, 200-message history cap; cancellation flag in cache (`nvoos_acp_cancel_<id>`, 1 h). |
| `TranscriptAcpSessionProjector` | Projects into `TranscriptStoreInterface` (`nvoos_transcripts`): validates id (1–128 chars), skips unavailable store and tenant mismatch, maps user/assistant text, allowlisted metadata, throws on rejected save; `forget()` lists by `session_id` and deletes idempotently. |
| `NvoosServiceProvider` | Binds `DatabaseAcpSessionStore`, `TranscriptAcpSessionProjector` (and `AcpSessionProjectorInterface`), and `AcpSessionStoreInterface` selection: cache fallback when `oos.acp.store=cache` or table absent; otherwise DB store, wrapped in `ProjectingAcpSessionStore` unless `oos.acp.transcript_projection=false`. Projection failures log content-free fields. |
| Config `nvoos.php` (`acp`) | `session_ttl`, `permission_ttl`, `store` (`NVOOS_ACP_STORE`, default `database`), `transcript_projection` (`NVOOS_ACP_TRANSCRIPT_PROJECTION`, default true), `reconcile_batch` (`NVOOS_ACP_RECONCILE_BATCH`, default 100). |
| App commands | `nvoos:reconcile-acp-projections [--limit] [--force] [--dry-run]` iterates distinct estates and pins `TenantContext::runAs()` per estate; `nvoos:prune-acp-sessions [--days] [--dry-run]` deletes expired rows across estates. |
| Scheduler | `nvoos:reconcile-acp-projections` every 15 minutes; `nvoos:prune-acp-sessions` daily at 03:40; both `withoutOverlapping()`. |

## 5. Data model and projection mapping

### 5.1 WordPress `{prefix}mcp_ai_acp_sessions` (schema v2)

Existing columns from PR #9015: `session_id` (PK), `principal_id`, `tenant_id`,
`assistant_id`, `cwd`, `title`, `record` (JSON), `history` (JSON),
`created_at`, `updated_at`. Additions:

- `projection_state VARCHAR(16) NOT NULL DEFAULT 'pending'`
- `projected_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0`
- index `projection_state_updated (projection_state, updated_at)`

The record JSON carries `config`, `cancelled`, `user_id`, and empty `messages`;
scalar columns are authoritative for indexed fields. Schema option is bumped to
`2` and `maybe_install()` applies `dbDelta` on upgrade.

### 5.2 Projection record (WordPress CCT)

| CCT field | Value |
|---|---|
| `session_key` | ACP `session_id` (max 96 chars; regex `^[A-Za-z0-9_-]{1,96}$`) |
| `user_id` / `cct_author_id` | Session WordPress `user_id` (> 0) |
| `assistant_id` | Session `assistant_id` as string |
| `assistant_model` | `config.model`, else `unknown-model` |
| `request_payload` | JSON `{messages: [{role, content}], options: {source: acp, session_id, cwd}}` |
| `response_payload` | JSON `{source: acp}` |
| `metadata` | JSON `{source: acp, acp: {session_id, principal_id, tenant_id, user_id, assistant_id, cwd, title, message_count, created_at, updated_at}}` |
| `request_started_at` / `response_completed_at` | UTC `gmdate('Y-m-d H:i:s', created_at/updated_at)` |

Messages keep only `user`/`assistant` roles with non-empty text after
`AcpContentMapper::textFromMessageContent()` and invalid-UTF-8 scrubbing. System
prompts, tool output, `config`, permission decisions and credentials are never
copied.

### 5.3 Laravel `nvoos_acp_sessions`

| Column | Type | Notes |
|---|---|---|
| `session_id` | string(64) PK | `sess_<32 hex>` |
| `principal_id` | string(191) default `''` | `laravel:user:<id>` or `laravel:token:<id>` |
| `tenant_id` | string(64) default `''` | estate scope |
| `assistant_id` | unsignedBigInteger default 0 | |
| `cwd` | text nullable | |
| `title` | text nullable | |
| `record` | longText | JSON record (config/cancelled/user_id/messages) |
| `history` | longText | JSON array (max 200) |
| `created_at` / `updated_at` | unsignedBigInteger default 0 | unix seconds |
| `projection_state` | string(16) default `pending` | |
| `projected_at` | unsignedBigInteger default 0 | |

Indexes: `nvoos_acp_sessions_tenant_principal_updated_index (tenant_id,
principal_id, updated_at)`, `nvoos_acp_sessions_tenant_updated_index (tenant_id,
updated_at)`, `nvoos_acp_sessions_projection_state_updated_index
(projection_state, updated_at)`.

### 5.4 Projection record (Laravel transcript)

`TranscriptStoreInterface::save()` upserts on `(tenant_id, session_id)` with
`assistant_id` (string or null), `messages` (same canonical list as WordPress),
and `metadata` = the same allowlisted `{source: acp, acp: {...}}` block.

## 6. State machine and failure semantics

```text
create/update/appendMessage ──▶ projection_state = pending, projected_at = 0
        │
        ├─ project() returns synced ──▶ synced
        ├─ project() returns skipped ─▶ skipped
        └─ project() throws ──────────▶ failed  (+ content-free log)
reconcile(batch, includeSkipped=false) ──▶ pending + failed (oldest first)
reconcile(..., includeSkipped=true / --force) ──▶ also skipped
```

- Projection runs synchronously after each content write through the decorator.
- A projectable session that fails is marked `failed` and logged with session id,
  operation and exception class only. The ACP turn still succeeds.
- Missing transcript store, JetEngine absent, invalid session id, `user_id = 0`
  (WordPress) and tenant mismatch (Laravel) return `skipped` rather than failing.
- Reconciliation is bounded, idempotent and safe to run concurrently with turns
  because state updates touch only `projection_state` and `projected_at`.
- Expired sessions are excluded from `listUnprojected()` and pruned lazily (both
  hosts) and by the Laravel daily command; projected transcripts are retained
  with their own retention semantics.
- `session/delete` deletes the primary row and calls `forget()` to delete the
  projected transcript.

## 7. Security and privacy

- Projection metadata is an explicit allowlist; `config` is never copied.
  Permission decisions, API keys, tokens, MCP server env/headers and system
  prompts never reach the transcript surface.
- WordPress CCT rows are owned by `cct_author_id = user_id`; token-only
  principals are skipped because they have no WordPress user conversation list.
- Laravel projector refuses to project when the session tenant differs from the
  current estate resolver, and the store scopes reads/writes to the current
  estate.
- Failure logs contain identifiers only (session id, operation, exception class),
  never message text or provider errors verbatim.
- WordPress privacy export includes ACP session data and erase removes the user's
  ACP rows by `wp:user:<id>` principal.
- WordPress state markers use a targeted `$wpdb->update` on two columns only; the
  plugin remains PHP 8.1-safe (core classes conditionally loaded).

## 8. Operational surface

### WordPress

- Filter `wp_mcp_ai_acp_transcript_projection` (default true) — disable inline
  projection.
- Filter `wp_mcp_ai_acp_projection_reconcile_batch` (default 100).
- Cron event `wp_mcp_ai_acp_projection_reconcile` (hourly, scheduled on
  activation/`init` when the table exists, cleared on deactivation).
- CLI: `wp mcp-ai acp reconcile [--limit=<n>] [--force] [--dry-run]`.
- TTL: filter `wp_mcp_ai_acp_session_ttl` (default 30 days).

### Laravel

- Config/env: `oos.acp.session_ttl` (`NVOOS_ACP_SESSION_TTL`, 2592000),
  `oos.acp.store` (`NVOOS_ACP_STORE`, `database`|`cache`),
  `oos.acp.transcript_projection` (`NVOOS_ACP_TRANSCRIPT_PROJECTION`, true),
  `oos.acp.reconcile_batch` (`NVOOS_ACP_RECONCILE_BATCH`, 100).
- Commands: `php artisan nvoos:reconcile-acp-projections [--limit=<n>] [--force] [--dry-run]`,
  `php artisan nvoos:prune-acp-sessions [--days=<n>] [--dry-run]`.
- Schedule: reconcile every 15 minutes; prune daily at 03:40.

## 9. Rollout and compatibility

- WordPress: schema upgrade is additive via `dbDelta`; existing rows default to
  `projection_state = 'pending'`, so the first reconciliation pass backfills
  transcripts. Legacy transient sessions still migrate on first access.
- Laravel: migration is guarded and additive; installs that have not migrated
  fall back to `CacheAcpSessionStore` (the previous behavior) instead of failing.
- Both hosts keep the ACP wire contract unchanged; no editor/adapter update is
  required.
- Standalone Content Graph matrices skip the base plugin and are unaffected
  (their test bootstrap guards ACP table installation on `WP_MCP_AI_PATH`).

## 10. Validation

- `lib/core` ACP suite: 83 tests / 352 assertions; PHPStan clean.
- WordPress ACP suite (`tests/acp/`): 60 tests / 248 assertions; new store,
  projector and manager tests include schema v2, state reset, ordering, allowlist
  negatives and failure reporting.
- Laravel adapter suite: 888 tests / 4,640 assertions (2 skipped), including new
  `DatabaseAcpSessionStoreTest` and `TranscriptAcpSessionProjectorTest`.
- Laravel app feature tests: `AcpPersistenceTest` (6 tests / 55 assertions) plus
  existing `AcpTest`, `AcpPromptStreamTest`, `AcpSettingsTest`,
  `AdminTranscriptsTest`, `CoreOperationsTest` (37 tests / 238 assertions).
- Folder README compliance gate: 97 folders, 0 errors. Licence boundary check
  passes. PHPCS clean on changed plugin files (only pre-existing privacy
  parameter warnings remain).

## 11. Follow-ups (out of scope)

- Optional console filter/badge that distinguishes ACP-originated transcripts
  (metadata already carries `source: acp`).
- Message-level projection if transcript rendering ever needs streaming turn
  granularity beyond the capped history.
- Backfill command for pre-Proposal-209 Laravel cache sessions (cache entries
  cannot be enumerated reliably, so only newly durable rows are projected).
- Multi-database/connection awareness for the Laravel store if a host splits
  ACP sessions onto a separate connection.
