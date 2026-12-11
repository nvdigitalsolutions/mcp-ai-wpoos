# Build-time load discipline

A forge build is a burst of authenticated REST calls against the CMS. On a
healthy site that is a couple of minutes. On a struggling one it is the thing
that tips it over — and the way a failed build is retried makes it worse.

## The failure this rule exists for (2026-12-09)

A client build timed out at the default 15 s. It was retried 30 s later. The
server did not recover for ten minutes: **load average 100**, PHP-FPM workers
pinned, `wp-cron.log` reporting `Error establishing a database connection`.

The access log explained it:

```
GET /index.php?per_page=100&page=1&_fields=…  "…/products/3950/variations?…"  304.942
GET /index.php?per_page=100&page=1&_fields=…  "…/products/3122/variations?…"  307.286
```

Those are **seconds**, not milliseconds. Each aborted build left its variation
requests running server-side, holding a worker and a DB connection, and the
retry doubled the queue until MySQL refused new connections.

Three facts follow:

1. **`AbortSignal.timeout()` cancels the client, not the server.** The PHP
   request runs to completion regardless.
2. **A retry multiplies the in-flight work.** Two attempts are not one attempt
   try-twice; they are two full request storms overlapping.
3. **`wc/v3/products/<id>/variations` is per-product and expensive.** ~3 s each
   on an idle CMS, hundreds of seconds once the DB is saturated.

## Rules

- **Diagnose before retrying.** Never re-run a failed build on reflex.
- **Raise the timeout instead of accepting a short one.** A build that waits
  90 s is cheap; a build that aborts at 15 s and is retried is expensive.
  `WP_FETCH_TIMEOUT_MS=90000` (the loader reads it), or raise the client default.
- **Wait for recovery.** Orphaned requests drain on their own (~5 min). Watch
  the 1-minute load average fall; only restart php-fpm if it does not.
- **One build at a time per site.** Two developers, or CI plus a local run, is
  the same storm.
- **A managed (SSR) site does not need a rebuild for content.** The bridge's
  `/api/revalidate` tag purge is the content path; reserve builds for code.

## Diagnose from the server

```bash
uptime
tail -n 20  <app-root>/logs/php-app.slow.log
tail -n 12  <app-root>/logs/wp-cron.log
tail -n 5   <app-root>/logs/php-app.access.log
wp db query "SHOW FULL PROCESSLIST"
```

Signature of this failure:

| Signal | Value |
|---|---|
| `uptime` | 1-min load far above the 15-min average, still climbing |
| `wp-cron.log` | `Error establishing a database connection` |
| `php-app.slow.log` | many `script_filename = …/index.php` entries, no useful frame |
| `php-app.access.log` | `variations?per_page=100` lines with `t=300+` |

Do not read the slow-log stack as the cause. It usually points at bootstrap
(`create_initial_post_types`, a plugin `file_exists`), because that is where the
worker was when it was sampled — the *wait* is in the database.

## Recovery

Orphaned requests finish. Load falls on its own. Restarting php-fpm is the last
resort: it kills every in-flight request, including other apps' traffic in a
shared pool, and it does not fix the tabling by itself.

## Per-request latency outweighs request count (2026-12-12)

Before optimising how many requests a build makes, measure how long **one**
request takes. A local replica of a production CMS was serving `/wp-json/` in
22 s and a single media lookup in 25 s while static files served in 20 ms. The
build had not failed; it was making ~600 calls at 25 s each.

### The mount trap

The plugin was bind-mounted into the container from a whole development
worktree — 566,374 files including `node_modules` and demo apps. Every PHP
`require` paid ~35 ms of bind-mount latency, and the request included 1,688
files. Boot: 53–60 s. The same files served from a Docker volume: **0.27 s**.

Symptom to recognise: static assets are instant, raw PHP (`<?php echo`) is
instant, queries are fast (`SAVEQUERIES`: 69 queries / 0.06 s), opcache reports
all hits — and the request still takes tens of seconds, growing erratically.

Diagnose in this order:

```bash
docker stats --no-stream <wp>                        # CPU idle? not a hot loop
curl -w '%{time_total}' .../wp-json/                 # per-request cost
docker inspect <wp> --format '{{range .Mounts}}{{.Source}}{{"\n"}}{{end}}'
```

Then bisect plugins without touching the database — a temp mu-plugin:

```php
add_filter( 'option_active_plugins', fn() => array() );   // 0.1 s boot => a plugin
```

and narrow with a file list until one plugin owns the time. Phase marks
(`muplugins_loaded` → `plugins_loaded` → `setup_theme` → `init` → `wp_loaded`)
tell you whether the cost is include-time or hook-time.

**Rule:** a forge source must boot in well under a second. Anything slower is
a source-environment fault to fix, not build slowness to tolerate.

### Batch attachment lookups

The loader resolved featured and inline attachment ids one
`wp/v2/media/<id>` request at a time. WP core accepts `?include=1,2,3…` for up
to 100 ids, so the same work is one request per hundred images. Batch it, and
bisect a failed batch down to single ids so one bad id cannot cost the batch its
images. A test should assert the shape: *two images, one request*.

## The upstream fix: cache the variant matrix

PDP is SSR and hydrates variants on every cache miss, so a product page costs
the full variation round-trip. A per-process map — product id → matrix, TTL a
few minutes, bounded entry count — turns a ~5 s PDP into ~50 ms on the second
view and removes the build-storm failure mode for readers.

Check whether the function even lives in the shared lib before planning the
change: in one hosted build it existed only in the scaffolded project's
`src/forge/`, not in `lib/`. A site-local feature cannot be fixed upstream until
it is promoted.
