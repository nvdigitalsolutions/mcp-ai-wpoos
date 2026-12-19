# Proposal 209 — Research: Durable ACP Session Persistence and Transcript Projection

**Companion to:** [209-acp-durable-session-persistence-proposal.md](./209-acp-durable-session-persistence-proposal.md)
**Date:** 2026-12-15

## 1. Research question

How should NV oOS persist Agent Client Protocol (ACP) conversations across both
hosts so that:

- `session/load`/`session/resume` keep working after cache flushes, deploys and
  object-cache eviction;
- previous ACP conversations appear alongside chat transcripts in each host's
  existing console surfaces;
- projection failures cannot break an active agent turn or leak conversation
  secrets into logs or metadata; and
- the solution fits the existing WordPress plugin and Laravel runtime without
  introducing a new protocol or a new orchestration dependency.

## 2. Observed failure and root cause

The reported error was:

```text
Resource not found: {
  "sessionId": "sess_a7d845fd10a3cdb96342cff74432834b"
}
```

ACP `session/load` maps a missing/foreign/expired session to `-32002 Resource not
found`. The session had existed; the store had lost it.

### 2.1 Why cache-backed sessions fail

Both hosts originally stored sessions in a volatile cache:

- **WordPress transients** (`acp_sess_*`, `acp_hist_*`). Without an external
  object cache they live in `wp_options` and survive until expiry; with Redis or
  Memcached they are cache entries. A Breeze purge, plugin update, Redis
  eviction, failover to a fresh cache, or environment migration removes them.
- **Laravel `Cache` facade** (`CacheAcpSessionStore`). The same class of event:
  `cache:clear`, Redis restart/eviction, cache store change, or deploy that
  flushes the cache.

Caches are designed for expendable data with best-effort persistence. Redis
persistence options (RDB/AOF) reduce but do not eliminate loss and do not give
per-key durability guarantees across eviction policies, cache flushes or store
substitution. A conversation that the user expects to resume is domain data, not
a cache entry.

This is the same failure previously fixed for the SPA thread tables and other
durable host stores (Proposal 149 conventions: settings, transcripts, memories
and security snapshots are database rows scoped by estate).

### 2.2 Why ACP sessions were invisible in conversation lists

The console conversation surfaces read transcript rows, not ACP session rows:

- WordPress: JetEngine CCT `ai_chat_transcripts`, keyed by `session_key`, used by
  the chat history UI and transcript repository.
- Laravel: `nvoos_transcripts`, exposed through `/api/v1/chat-transcripts` and
  the admin Transcripts page.

ACP sessions were stored separately with no write path into those surfaces, so
even a live session could not appear in the console. The request therefore had
two independent parts: **durability** of the primary session store, and
**visibility** through a derived read model.

## 3. Industry patterns reviewed

### 3.1 Primary store vs read model (CQRS-lite)

A widely used pattern separates the write/source-of-truth record from derived
read models:

- **Primary store:** authoritative, transactional, required for correctness
  (`session/load` reads here).
- **Read model / projection:** derived, eventually consistent, rebuildable,
  optimized for queries in another surface (conversation lists).

The key rule is that serving a primary operation never depends on a projection.
If the projection fails, the primary write still succeeds and the projection is
retried/rebuilt. This maps directly to the ACP requirement that chat turns never
fail because the console list is temporarily unavailable.

**Applied:** `ProjectingAcpSessionStore` is a decorator over the primary store;
`AcpSessionProjectorReconciler` rebuilds/pages through unprojected rows.

### 3.2 Transactional outbox / reconciliation vs distributed transactions

A distributed transaction across the session table and the transcript store is
not available (two different schemas, different hosts, optional JetEngine).
Industry practice is either:

1. **Transactional outbox:** record the intent in the same transaction as the
   primary write, then a worker delivers it (at-least-once) until acknowledged.
2. **Inline best-effort + state column reconciliation:** attempt the projection
   after the primary write, persist a state (`pending`/`synced`/`failed`/
   `skipped`), and sweep non-synced rows on a schedule.

For NV oOS, the second is proportionate: one row per session, idempotent upsert,
no external broker, and the same model works on WordPress (WP-Cron/WP-CLI) and
Laravel (scheduler/artisan). The `projection_state`/`projected_at` columns are
the durable acknowledgement the sweep uses. This is an outbox-lite design: the
primary row's projection state *is* the outbox entry.

### 3.3 Idempotency and at-least-once delivery

At-least-once delivery requires idempotent consumers. Both projectors upsert by
session key:

- WordPress: `find_existing_session_id()` then `update_item()` with `_ID` when a
  row exists (otherwise create).
- Laravel: `TranscriptStore::save()` upserts by `(tenant_id, session_id)`.

Re-projecting the same session therefore updates one row rather than creating
duplicates. `forget()` is also idempotent (deleting an absent projection is a
no-op), matching ACP's idempotent `session/delete`.

### 3.4 Data minimization and privacy by design

GDPR Article 5(1)(c) (data minimisation) and the general privacy-by-design
principle argue for copying only the fields a surface needs. Transcript surfaces
display user/assistant conversation text and a small metadata set. Everything
else on an ACP session (`config.permission_decisions`, MCP server env/headers,
provider API keys, system prompts, token material) must not be copied.

Separate from projection, the primary session rows contain conversation content
and must participate in privacy export/erase (WordPress Personal Data
Exporter/Eraser API) and retention deletion. The WordPress privacy exporter
exports ACP rows owned by the user's principal; the eraser deletes them.

### 3.5 Allowlist vs denylist

Security reviews consistently recommend allowlisting egress fields rather than
denylisting dangerous keys. A denylist must anticipate every future secret field
added to `config`. Both projectors build the metadata array explicitly from a
fixed set of scalar fields and never serialize `config`. Tests assert that a
secret-heavy session produces a transcript with no secret, no permission
decision, no MCP env/header and no system prompt.

### 3.6 Tenant/estate isolation

Proposal 149 established per-estate scoping for durable stores in the Laravel
adapter: the tenant resolver is a closure invoked per query (so long-lived Octane
workers read the current request estate, not the boot-time value). The ACP
database store follows the same seam, and the projector refuses to project a
session belonging to a different estate. The reconciliation command iterates
distinct estates and pins `TenantContext::runAs()` per estate because the store
and projector resolve the estate per call.

### 3.7 Retention and expiry

Retention is a data-lifecycle concern, not a cache concern:

- Lazy expiry on read keeps sessions bounded without a tight cron dependency.
- A scheduled prune (Laravel `nvoos:prune-acp-sessions`) bounds abandoned rows.
- Projected transcripts are not deleted when the ACP session expires: they are
  conversation history with their own retention (`nvoos_transcripts` prune /
  WordPress transcript lifecycle). Deleting an ACP session explicitly
  (`session/delete`) is different: the user asked to remove the conversation, so
  the projection is removed too.

## 4. Option comparison

| Option | Durability | Console visibility | Complexity | Risks | Verdict |
|---|---|---|---|---|---|
| A. Keep cache-only sessions; rely on Redis persistence | Weak — eviction/flush still loses data | None | Low | The reported bug remains; host-specific cache behavior | Reject |
| B. Store ACP sessions directly in the transcript CCT/table | Strong | Built in | Medium | Couples `session/load` to optional JetEngine (WP) and to a transcript schema; config/history shape mismatch; migration hard | Reject |
| C. Dedicated durable session table only (no projection) | Strong | None outside ACP client | Medium | Users still cannot resume from the console; original visibility complaint unresolved | Partial |
| D. WordPress table (already in PR #9015) + Laravel table + allowlisted best-effort projection with state + reconciliation (chosen) | Strong | Yes, in existing surfaces | Medium | Projection can lag; must keep metadata allowlisted and scope tenant/user correctly | **Adopt** |
| E. Full event-sourced message store with per-message rows + async projection worker | Strong | Yes | High | Overkill: bounded history (200), no broker in WordPress, migration and operational cost high | Defer (D-15) |

### 4.1 Why not CCT as the primary store (WordPress)

JetEngine is an optional dependency. `session/load` must work on a site without
JetEngine, and the CCT schema is not designed for ACP session config/cancel flags
or transactional updates. The CCT row is also a conversation surface with its own
`session_key` uniqueness and author semantics. Making the CCT primary would make
ACP availability depend on a third-party plugin and complicate upgrades.

### 4.2 Why a message child table was deferred

History is capped at 200 entries and `session/load` already replays the whole
array. A child table would add migration/ordering/retention complexity and
another query path for no current requirement. The primary row's `history`
column is normalized into `AcpSessionStoreInterface::getHistory()` and the
projection flattens it. If turn-level transcript rendering or per-message
retention is later required, a child table can be introduced behind the same
store contract.

## 5. Host-specific findings

### 5.1 WordPress

- `dbDelta()` is the supported way to add columns/indexes to a plugin table. The
  schema version option drives lazy `maybe_install()` so existing installs
  upgrade on the first ACP request after deploy without reactivation.
- The plugin deliberately keeps `includes/acp/` PHP 8.1-safe and conditionally
  declares ACP classes only when `lib/core` interfaces exist. The projector and
  store follow that guard; schema normalization uses arrays/loose params rather
  than 8.2-only features.
- WP-Cron is traffic-driven and can be delayed, so the reconciliation command
  (`wp mcp-ai acp reconcile`) is the operator escape hatch and the decoder must
  also be retried lazily. `--dry-run` lists candidates without state changes.
- The transcript repository keys rows by `session_key` and resolves existing row
  ids per user; the projector uses that repository rather than raw CCT queries,
  reusing its upsert/delete semantics.
- Token-only principals (`wp:user:0`) have no CCT author; projecting them would
  either write an unowned row or collide with user rows. Skipping is explicit and
  recorded as `skipped`, so `--force` can retry later if a user owner is added.
- WordPress privacy API expects exporters/erasers to be registered and scoped to
  the user's email. ACP rows are keyed by principal (`wp:user:<id>`), so export
  and erase look up by that exact principal rather than by user meta.
- A per-request options/cache lookup plus `dbDelta` on every request would be
  expensive; `maybe_install()` is guarded by an options check and a static flag.

### 5.2 Laravel

- Laravel migrations in this adapter are guarded with `Schema::hasTable` /
  `hasColumn` because dev databases can drift and SQLite is used in tests.
  Column defaults keep existing rows valid.
- The package binds stores as transient (`bind`, not `singleton`) because tenant
  resolution is per call and an instance captured at boot would pin the estate.
  The same applies to the ACP store and projector bindings.
- `CacheAcpSessionStore` remains useful as a fallback: absent table or explicit
  `oos.acp.store=cache` keeps an unmigrated install functional. Storing sessions
  only in cache is now a fallback rather than the default.
- Cancellation flags are short-lived (1 hour) and semantically ephemeral; keeping
  them in cache is appropriate and avoids a write to the session row on every
  cancel/close.
- Laravel's scheduler only runs where `schedule:work`/`schedule:run` runs (the
  repo's compose stack has a dedicated scheduler container). Reconcile/prune
  commands are also available for manual invocation and tests; the app's
  `bootstrap/app.php` registers both commands alongside existing maintenance
  commands.
- Laravel's `TranscriptStoreInterface::save()` upserts on the tenant/session
  unique key; it writes `tenant_id` from its own resolver and accepts assistant
  id/messages/metadata. The projector therefore only passes those fields and
  relies on the transcript store for UUIDs and timestamps.
- `AcpPrincipal::$userId` is preserved by `AcpSessionManager::create()` so both
  hosts have a consistent owner id on the record (WordPress CCT needs it;
  Laravel keeps it in record/metadata for parity).

### 5.3 Shared core

- The decorator must not assume the inner store supports projection state (the
  in-memory test store and the cache store do not); it checks
  `instanceof AcpProjectionStateInterface` before recording state, while still
  projecting when a projector is configured.
- `AcpSessionProjectorReconciler` refuses a store without projection-state
  support because it cannot track retries (`InvalidArgumentException`). The
  Laravel reconcile command handles the cache-store case with an explicit no-op
  message.
- Failures must carry no content: the report closure receives session id,
  operation and the throwable; host reporters log only the exception class.

## 6. Testing findings

- WordPress `WP_UnitTestCase` tests must guard against the harness dropping
  temporary tables per test class; table install is handled in `tests/bootstrap.php`
  only when `WP_MCP_AI_PATH` is defined (so standalone Content Graph matrices do
  not run base-plugin setup).
- The WordPress store tests revealed a cleanup interaction: `create()` runs the
  throttled expired-row cleanup, so fixtures with ancient `updated_at` values
  were deleted immediately. Tests use current timestamps except where testing
  expiry explicitly.
- The Laravel adapter test harness needs `RefreshDatabase` (not just TestCase)
  for DB-backed store tests, and package migrations are loaded by the service
  provider. Tests using the default binding must assume the database store and
  wrap it in the projecting decorator; explicit config overrides test cache
  fallback and projection-off paths.
- Laravel test helper method names must not collide with Testbench
  (`session()` is inherited/public on `Orchestra\Testbench\TestCase`), hence
  fixture helpers named `acpSession()` / `sessionRecord()`.
- Docker Desktop bind mounts of the WordPress tree truncate PHPUnit directory
  discovery; individual test files and the Laravel container with native Linux
  paths run deterministically.

## 7. References and standards consulted

- Agent Client Protocol specification (session lifecycle, `session/load`
  replay semantics, `session/delete` idempotency) — as implemented in
  `lib/core/src/Application/Acp/` and documented in
  `docs/developer/acp-bridge-contract.md`.
- Proposal 149 tenancy and transcript conventions (estate-scoped durable stores,
  `TenantScope`, `nvoos_transcripts`).
- Proposal 208 ACP bridge contract and dual-host parity requirements.
- WordPress Plugin Handbook — `dbDelta`, custom tables, activation/deactivation,
  WP-Cron, WP-CLI, Privacy API (exporter/eraser).
- Laravel documentation — migrations and guards, query builder, cache, container
  binding lifetimes, HTTP tests, Artisan commands and task scheduling.
- Redis documentation — persistence (RDB/AOF), eviction policies and cache
  semantics; confirms cache durability is not a substitute for a database record.
- GDPR Article 5(1)(c) data minimisation and privacy-by-design principles
  (applied through allowlisted projection metadata and privacy export/erase).
- General distributed-systems practice — CQRS read models, transactional outbox
  and idempotent at-least-once consumers, applied here as inline best-effort
  projection plus a state column and reconciliation sweep.

## 8. Conclusion

The investigation supports the two-plane design:

1. A **durable, host-native primary store** for ACP sessions on both hosts
   (WordPress `{prefix}mcp_ai_acp_sessions` schema v2; Laravel
   `nvoos_acp_sessions`).
2. A **best-effort, allowlisted, idempotent transcript projection** into each
   host's existing conversation surface, tracked by `projection_state` and
   repaired by scheduled/operator reconciliation.

This fixes the reported `-32002` failure class, makes previous ACP conversations
visible in the console without coupling `session/load` to optional plugins or
schemas, and keeps secrets and tenant boundaries intact.
