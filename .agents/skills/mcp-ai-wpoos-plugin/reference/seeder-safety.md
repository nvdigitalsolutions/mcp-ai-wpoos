# NV oOS seed data — safety, diagnostics, and reset

Load this before changing the team, task-plan, profession, playbook, or base
knowledge seeders, or when one of those counts is unexpectedly large.

## Seeder inventory

| Dataset | Code | Canonical data | Post type | Gate |
|---|---|---|---|---|
| Teams | `includes/teams/class-wp-mcp-ai-team-seeder.php`, `includes/repositories/class-wp-mcp-ai-team-repository.php` | `includes/knowledge-base/teams/*.json` | `mcp_ai_team` | `wp_mcp_ai_teams_seeded` |
| Task plans | `includes/class-wp-mcp-ai-task-plan-seeder.php` | PHP (`get_example_task_plans()`) | `mcp_task_plan` | `wp_mcp_ai_task_plans_seeded` |
| Professions | `includes/professions/` seeders + `includes/services/class-wp-mcp-ai-profession-knowledge-base-loader.php` | `includes/knowledge-base/professions/*.json` | `mcp_ai_profession` | `wp_mcp_ai_professions_seeded` |
| Playbooks | `includes/professions/class-wp-mcp-ai-profession-playbook-seeder.php` | `includes/knowledge-base/profession-playbooks/` | profession meta / files | `wp_mcp_ai_playbooks_seeded` |
| Base knowledge | `includes/professions/class-wp-mcp-ai-profession-base-knowledge-seeder.php` | `includes/knowledge-base/profession-documents/` | profession meta / files | `wp_mcp_ai_profession_base_knowledge_seeded` |

The canonical knowledge-base files and the Content Graph mirror
(`plugins/nvoos-content-graph-ai-platform/data/knowledge-base/`) must stay
byte-identical. Edit the canonical copy, then copy it to the mirror.

## Failure mode this prevents

A fresh install/update leaves a seeder gate missing or unreadable. If the
seeder is hooked to `admin_init` and inserts unconditionally, every Heartbeat,
admin-ajax, or Action Scheduler queue-runner request can run it. Bulk inserts
can queue a cache-purge action per row; the queue runner is admin-ajax, which
fires `admin_init` again. The result is a self-feeding loop:

```text
admin-ajax / Heartbeat -> admin_init -> seeder -> inserts
      -> cache-purge actions -> queue runner -> admin-ajax -> admin_init ...
```

A non-autoloaded gate read through the `notoptions` negative cache can keep
returning false even after the DB row exists. The database may already contain
the gate while `get_option()` does not see it.

## Non-negotiable rules

1. Seed **once** on activation/upgrade or through WP-CLI — never on
   `admin_init`, `init`, or every admin request.
2. **Lock first** with an atomic primitive: `add_option()` with a unique lock
   name, or `wp_cache_add( $key, 1, 'group', $ttl )`. Release in `finally`.
3. **Upsert by slug**: `get_page_by_path( $slug, OBJECT, $post_type )`; if
   found, set `ID` and update. Never blind `wp_insert_post()`.
4. Store a **versioned gate** (dataset version/hash), not a bare `1`. Set it
   after a successful pass and clear `wp_cache_delete( 'notoptions', 'options' )`.
5. **Cap** inserts at `expected_count + 10%`; fail loudly instead of filling
   the table.
6. **Batch** large seeds and suppress cache-purge side effects; clear the
   purge queue once afterwards.
7. Validate **referential integrity**: every team member/agent slug must exist
   in the professions dataset. Fail the seed or log an explicit error.
8. Tests: run each seeder twice (count unchanged); hold the lock (no inserts);
   mismatch the expected count (refuse); replace path on a fixture (no
   duplicates).

## Implementation in this repo

| Piece | Location |
|---|---|
| Registry | `includes/knowledge-base/seed-registry.json` |
| Guard (lock, gate, ceiling) | `includes/class-wp-mcp-ai-seed-guard.php` |
| Guard (Content Graph standalone) | `plugins/nvoos-content-graph-ai-platform/src/Support/SeedGuard.php` |
| Team seeder | `includes/teams/class-wp-mcp-ai-team-seeder.php` |
| Task-plan seeder | `includes/class-wp-mcp-ai-task-plan-seeder.php` |
| Slug upsert | `WP_MCP_AI_Team_Repository::exists_by_slug()` / `save()` |
| Tests | `tests/test-seed-guard.php`, `tests/test-team-seeder-idempotent.php`, `tests/test-task-plan-seeder.php` |

Guard API: `run( $dataset, callable )` returns
`array( 'status' => 'seeded'|'skipped'|'locked'|'failed' )`. The callback
returns `true` or `WP_Error`; a `WP_Error` leaves the gate unset so the next
scheduled pass retries. `acquire()`/`release()` use an owner token, so a slow
run cannot release a lock taken by a newer run. Locks expire (`LOCK_TTL`).

Seeding is queued as **one** Action Scheduler action (`unique => true`) on the
first `admin_init` where the gate is unset. The `admin_init` callback never
writes. Both plugins share the gate option names on purpose, so a monolith
install running both never seeds twice.

**Create-if-absent semantics:** the seeders skip a record whose slug already
exists, in any non-trash status. They never overwrite an operator's edits and
never publish a draft. Refreshing defaults is a deliberate version bump plus a
WP-CLI/reseed run, not a side effect of an upgrade.

## Diagnostics

```bash
# Option state: get vs list vs DB (the notoptions trap)
wp option get wp_mcp_ai_teams_seeded --format=json
wp option list --search='*seeded*' --fields=option_name,option_value
wp cache get notoptions options

# Counts and duplicates
wp db query "SELECT post_type, COUNT(*) c FROM wp_posts
  WHERE post_type IN ('mcp_ai_team','mcp_ai_profession','mcp_task_plan')
  GROUP BY post_type"
wp db query "SELECT post_title, COUNT(*) c FROM wp_posts
  WHERE post_type='mcp_ai_team' GROUP BY post_title ORDER BY c DESC LIMIT 20"

# Action Scheduler backlog by hook
wp db query "SELECT hook, COUNT(*) c FROM wp_actionscheduler_actions
  WHERE status='pending' GROUP BY hook ORDER BY c DESC LIMIT 10"

# Long-lived FPM workers
ps -eo pid,user,etime,args | grep "php-fpm: pool <sys_user>" | grep -v grep
```

Also check `wp_mcp_ai` slow pages and the `php-app.slow.log` for
`admin-ajax.php` / `as_async_request_queue_runner`.

## Reset pattern (keep canonical, delete duplicates)

Safer than delete-all-and-reseed: keep the post whose `post_name` equals a
canonical slug (teams) and the lowest ID per canonical title (task plans).
This preserves original IDs and references.

1. Back up: `wp db export /home/master/<site>-pre-cleanup-$(date +%F).sql`.
2. Dry-run from the canonical loaders; report total/canonical/duplicate/missing.
3. Delete in batches of 1,000: `wp_postmeta`, `wp_term_relationships`, then
   `wp_posts`. Use `wp_defer_term_counting(true)`; do not call
   `wp_delete_post()` for tens of thousands of rows.
4. Never delete professions.
5. Clear the stale cache-purge hook backlog and its logs; keep unrelated
   scheduled actions.
6. Flush the object cache, delete `notoptions`, set the gates, verify counts
   stable over 30 seconds.

## Team-member repair

If teams were created before the professions existed, their
`_wp_mcp_ai_team_members` meta can be `a:0:{}`. Re-save each canonical team
with its **existing ID** so the repository resolves member slugs:

```php
$team['id'] = (int) $existing_id;
$repo->save( $team );
```

Passing the ID prevents a new insert. Dry-run first and list any member slug not
found in the profession set; fix the team JSON (or add the profession) rather
than accepting a partial team. Clear the Breeze purge burst afterwards.

## Expected counts

Expected counts belong in a **registry/manifest**, not in code comments. The
registry should list each dataset's path, expected count, key, post type, gate,
and hash. The seed guard should compare live counts to the registry and refuse
or alert when the count exceeds the expected count.
