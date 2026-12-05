# Utility Scripts - NV oOS

This directory contains utility scripts for development, testing, and maintenance of the NV oOS plugin.

## Migration Scripts

### `migrate-settings-to-connections.php`

Migrates API credentials from plugin settings to Remote Site Connections.

**Usage:**
```bash
# Dry run (shows what would be migrated)
php bin/migrate-settings-to-connections.php --dry-run

# Run migration
php bin/migrate-settings-to-connections.php

# With verbose output
php bin/migrate-settings-to-connections.php --verbose
```

**Supported Services:**
- iSAMS (School Management)
- Flowhub (POS/Retail)
- PayHere (Payment Gateway)
- QuickBooks (Accounting)

**Documentation:** See [docs/REMOTE_CONNECTION_MIGRATION.md](../docs/REMOTE_CONNECTION_MIGRATION.md) for detailed migration guide.

---

## MCP Bridge (stdio ↔ HTTP)

### `mcp-bridge.js` — HTTP relay for local MCP clients

Dependency-free Node relay that bridges a newline-delimited JSON-RPC stdio
channel (what Zed's context server client speaks) to the NV oOS MCP endpoint.

**Usage (Zed `context_servers`):**
```json
{
  "command": "node",
  "args": ["bin/mcp-bridge.js"],
  "env": {
    "MCP_AI_BASE_URL": "https://your-site/wp-json/mcp-ai/v1/mcp",
    "MCP_AI_TOKEN": "cred_xxxxx.SECRET"
  }
}
```

| Env var | Default | Purpose |
|---|---|---|
| `MCP_AI_BASE_URL` | — (required) | Full URL of the MCP endpoint |
| `MCP_AI_TOKEN` | — | Bearer credential (`cred_…` or `op_…`) |
| `MCP_AI_HOST_HEADER` | unset | Override the HTTP `Host` header for tunnelled/proxied endpoints |
| `MCP_AI_HTTP_TIMEOUT` | `120000` | Request timeout in ms |
| `MCP_AI_BRIDGE_NAME` | unset | Declares this bridge's identity — stamped as the `X-MCP-Bridge-Name` header and surfaced by the site's `mcp_server_info` tool / `list_mcp_tools` `_meta` block (purely informational). Set it to the Zed `context_servers` key, e.g. `nvoos-ideabits-gateway-basic` |
| `MCP_AI_COOKIE` | unset | Static `Cookie` header for every upstream request (manual-session escape hatch; wins over the login bootstrap) |
| `MCP_AI_LOGIN_URL` | unset | Login endpoint that answers with `Set-Cookie` session headers — must be same-origin with `MCP_AI_BASE_URL` (e.g. `https://astro.nvoos.cloud/api/auth/login`) |
| `MCP_AI_LOGIN_EMAIL` | unset | Login credential — default body is `{ email, password }` |
| `MCP_AI_LOGIN_PASSWORD` | unset | Login credential |
| `MCP_AI_LOGIN_BODY` | unset | Raw JSON body override for the login POST (wins over the email/password pair) |

Notifications (JSON-RPC messages without an `id`) are forwarded but never
answered on stdout, per the MCP spec.

### `mcp-bridge-ssh.js` — for SSH-only sites

Same bridge, but it owns the SSH port-forward so no manual tunnel is needed:
it starts `ssh -N -L`, waits until the forward accepts connections, then runs
`mcp-bridge.js` against `127.0.0.1`. The tunnel dies with the bridge — its
stdin is held open so that even a hard kill (Zed terminating the server)
closes the pipe and makes `ssh` exit rather than orphaning the forward.

**Prerequisite:** SSH key auth. `ssh <user>@<host> -p <port>` must work
non-interactively (add your public key to the server's `~/.ssh/authorized_keys`).
Password prompts are not supported — a spawned process has no TTY.

**Usage (Zed `context_servers`):**
```json
{
  "command": "node",
  "args": ["bin/mcp-bridge-ssh.js"],
  "env": {
    "MCP_AI_SSH_USER": "your-ssh-user",
    "MCP_AI_SSH_HOST": "203.0.113.10",
    "MCP_AI_SSH_PORT": "2222",
    "MCP_AI_TOKEN": "op_xxxx.SECRET"
  }
}
```

| Env var | Default | Purpose |
|---|---|---|
| `MCP_AI_SSH_USER` | — (required) | SSH login user |
| `MCP_AI_SSH_HOST` | — (required) | SSH host |
| `MCP_AI_SSH_PORT` | `22` | SSH port |
| `MCP_AI_SSH_REMOTE_HOST` | `localhost` | Web-server host, from the server's perspective |
| `MCP_AI_SSH_REMOTE_PORT` | `80` | Web-server port (Cloudways stacks may use `8080` for Apache; probe with `curl` over SSH) |
| `MCP_AI_LOCAL_PORT` | auto free port | Pin the local forward port (normally not needed) |
| `MCP_AI_SSH_EXTRA_ARGS` | — | Extra ssh args, e.g. `"-i <path-to-ssh-key> -o ProxyJump=bastion"` |
| `MCP_AI_SSH_BATCH_MODE` | `1` | Set `0` only with an SSH_ASKPASS helper configured |
| `MCP_AI_SSH_READY_MS` | `15000` | Tunnel startup budget |
| `MCP_AI_BASE_PATH` | `/wp-json/mcp-ai/v1/mcp` | MCP route path |
| `MCP_AI_HOST_HEADER` / `MCP_AI_HTTP_TIMEOUT` / `MCP_AI_BRIDGE_NAME` | — | Forwarded to the relay |
| `MCP_AI_ENV_FILE` | `~/.nvoos-bridge.env` | Env file (KEY=value lines) — keep the token out of `settings.json` by putting it here instead |

**Verify the web port before first use** — over SSH, run
`curl -s -o /dev/null -w "%{http_code}\n" http://localhost:80/wp-json/mcp-ai/v1/status`
(and `:8080` / `:443`). If you get `301`, the app has a force-HTTPS rule:
set `MCP_AI_HOST_HEADER` to the canonical site host, or tunnel the HTTPS port
with `MCP_AI_SSH_REMOTE_PORT=443` + a hosts entry so the certificate matches.

**Tests:** `node bin/test-mcp-bridge-ssh.js` — exercises tunnel startup,
roundtrip, notification suppression, timeout errors, and orphan-free teardown
using an in-process fake ssh + fake MCP endpoint (no infrastructure needed).

### `hermes-mcp-server.js` — drive a Hermes Agent from Zed

MCP server that translates tool calls into the Hermes Agent **WebUI REST API**
(login + session cookie + async submit/poll chat). Zed spawns it as a local
stdio context server; it talks to the WebUI over public HTTPS — no SSH, no
tunnel.

| Tool | What it does |
|---|---|
| `hermes_list_sessions` | List agent sessions (id, title, model, counts, workspace) |
| `hermes_chat` | Send a message and wait for the agent's answer (async submit + poll; optional `session_id`, `approval_choice`, `timeout_ms`) |
| `hermes_session_detail` | Full detail for one session |
| `hermes_sync_skills` | Sync the repo `.agents/skills/` tree to the agent's skills (upsert `SKILL.md` files; optional `names` filter and `remove_missing` prune) |

| Env var | Default | Purpose |
|---|---|---|
| `HERMES_WEBUI_URL` | — (required) | WebUI base URL, e.g. `https://box.example.com:9610` |
| `HERMES_WEBUI_PASSWORD` | — (required) | WebUI login password |
| `HERMES_SESSION_ID` | — | Default session for `hermes_chat` (else newest) |
| `HERMES_CHAT_TIMEOUT` | `300000` | Total wait budget for `hermes_chat` in ms (agent runs take minutes). If the budget expires, the run keeps going server-side and the tool returns `status: "still_running"` with the `stream_id` |
| `HERMES_APPROVAL_MODE` | `once` | Default answer to the approval gate: `once`, `session`, `always`, `deny`, or `ask` (leave it pending). Per-call override via `hermes_chat`'s `approval_choice` |
| `HERMES_WEBUI_INSECURE` | unset | `1` to skip TLS verification (self-signed certs) |
| `HERMES_SYNC_SKILLS_ON_START` | `1` | After the MCP handshake, diff `.agents/skills/` against the agent and upload changed/new skills. Set `0` to disable |
| `HERMES_SYNC_SKILLS_DIR` | `.agents/skills` | Override the local skills directory |

Session cookies expire (1h TTL on the WebUI) — the server re-logins
automatically on 401/403/302 and retries once.

**Async chat.** `hermes_chat` submits via `/api/chat/start` and polls
`/api/chat/stream/status`, so a run keeps executing server-side even if
Zed's MCP client drops the connection mid-run — reconnect and re-check the
session for the answer. A run parked on the approval gate is answered
automatically with the configured choice (default `once`); `ask` leaves it
pending and returns `status: "needs_approval"`.

**Skill sync.** The server refreshes the agent's skills from the repo's
`.agents/skills/` on startup (every Zed session, so pulling updated skills and
reconnecting is enough) and on demand via the `hermes_sync_skills` tool. The
sync is idempotent: unchanged skills are skipped, new/changed `SKILL.md` files
are uploaded through the WebUI skills API. Extra files inside a skill directory
(scripts, references) cannot be uploaded — the WebUI API writes `SKILL.md` only.
`remove_missing: true` deletes remote skills absent from the repo; leave it off
unless you are sure the agent has no self-authored skills worth keeping.

**Usage (Zed `context_servers`):** keep the password out of settings.json
via `~/.nvoos-bridge.env` (`HERMES_WEBUI_URL=…`, `HERMES_WEBUI_PASSWORD=…`):
```json
{
  "command": "node",
  "args": ["bin/hermes-mcp-server.js"]
}
```

**CLI / git hook.** `node bin/sync-skills-to-hermes.js` runs the same sync
standalone (`--remove-missing`, `--names=a,b`, `--dir=…`, `--json`). Wire it
into git so every pull refreshes the agent:

```sh
# .git/hooks/post-merge (chmod +x)
#!/bin/sh
node bin/sync-skills-to-hermes.js >> .hermes-skill-sync.log 2>&1 || true
```

**Tests:** `node bin/test-hermes-mcp-server.js` — handshake, tool dispatch,
session fallback, async chat (submit/poll, approval gate, wait-budget expiry),
cookie-expiry re-login, stdin-EOF drain, and the skill-sync paths (upsert,
names filter, remove_missing, startup auto-sync, CLI) against a fake WebUI
(no real infrastructure needed).

---

## Queue Worker (`queue-worker.php`)

`php bin/queue-worker.php` processes async jobs from the job queue (DB table
`wp_mcp_ai_concurrent_jobs`, or RabbitMQ when available) outside the request
lifecycle. One-shot by default; `--daemon` runs a continuous loop.

| Flag | Purpose |
|---|---|
| `--rabbitmq` | Consume from RabbitMQ instead of the DB queue |
| `--daemon` | Run continuously (default: one batch, then exit) |
| `--memory-limit=256M` | Memory ceiling — worker exits at 90% usage |
| `--max-jobs=N` | Exit after processing N jobs |
| `--timeout=N` | Exit after N seconds (cron deployments use `--timeout=55`) |
| `--batch-size=N` | Jobs per batch; default comes from the `wp_mcp_ai_queue_worker_batch_size` filter (3). Passed through to the RabbitMQ batch path |
| `--help` | Usage summary |

**Boot-order constraint.** CLI args are parsed before `wp-load.php`, so
WordPress helpers (`absint()`, `apply_filters()`) are unavailable at that
point — cast values directly and apply the batch-size filter after bootstrap.

**Empty-queue guard.** Some php-amqp builds return `null` (not `false`) from
`AMQPQueue::get()` on an empty queue; the worker treats anything that isn't
an `AMQPEnvelope` as "no messages".

**Deployment:** Cloudways cron (`--timeout=55`), Cloudways Autonomous daemon
(`--daemon`), or systemd — see the header comment in `bin/queue-worker.php`
and [`docs/operations/queue-worker-systemd.md`](../docs/operations/queue-worker-systemd.md).
Architecture:
[`docs/project/proposals/009-rabbitmq-integration-proposal.md`](../docs/project/proposals/009-rabbitmq-integration-proposal.md),
[`docs/project/proposals/011-queue-worker-implementation-plan.md`](../docs/project/proposals/011-queue-worker-implementation-plan.md).

---

## ML Worker (`ml-worker.php`)

`php bin/ml-worker.php` is a dedicated RabbitMQ consumer for `nvoos.ml.train`
jobs on the `ml.training` queue. Model fits can take minutes, so they are kept
out of the interactive tool queue and given a 6-hour message TTL.

| Flag | Purpose |
|---|---|
| `--daemon` | Poll continuously (default: drain available messages and exit) |
| `--memory-limit=512M` | Memory ceiling (default 512M) |
| `--max-jobs=N` | Exit after processing N jobs |
| `--timeout=N` | Exit after N seconds (cron deployments use `--timeout=55`) |
| `--help` | Usage summary |

Deployment, topology, verification, and the DLQ replay runbook:
[`docs/operations/rabbitmq-ml-consumer.md`](../docs/operations/rabbitmq-ml-consumer.md).
The generic `queue-worker.php --rabbitmq` remains the fallback when no
dedicated ML consumer is deployed.

---

## Playground Blueprint Generator (`generate-content-graph-blueprint.php`)

`php bin/generate-content-graph-blueprint.php` generates the two WordPress
Playground blueprint files for the NV oOS Content Graph "Project Asteria"
demo from `plugins/nvoos-content-graph/blueprints/seed-content.php`:

| Output | Role |
|---|---|
| `plugins/nvoos-content-graph/.wordpress-org/blueprints/blueprint.json` | wp.org Live Preview blueprint (plugin pre-installed by the preview loader; mirrors SVN `assets/blueprints/blueprint.json`) |
| `plugins/nvoos-content-graph/blueprints/demo.json` | Standalone demo for shareable links (installs the plugin from wordpress.org) |

The generated files are committed; re-run the generator after editing the
seed content. See [`plugins/nvoos-content-graph/docs/playground-blueprint-plan.md`](../plugins/nvoos-content-graph/docs/playground-blueprint-plan.md)
for the full plan and validation checklist.

---

### `generate-ollama-blueprint.php` — NV oOS Complete × Ollama demo

`php bin/generate-ollama-blueprint.php` generates `blueprints/ollama-demo.json`
from `blueprints/ollama-demo.php`: installs the NV oOS Complete bundle
(repo raw ZIP), pre-wires the plugin to the user's **local Ollama**
(`http://localhost:11434` — Playground runs WordPress in the browser, so
localhost IS the user's machine), creates a demo assistant + an
"Ollama Test Lab" page embedding the **legacy `[mcp_ai_chat]`** surface
with a self-diagnosing `[ollama_status]` banner mu-plugin, and lands on the
chat. A second page, **"Ollama Test Lab (Pro SPA)"**, offers the Pro SPA v2
shortcode (`[nvoos_pro_spa]`) for users who want the full toolkit UI. See
[`blueprints/README.md`](../blueprints/README.md) for the CORS setup users
must run once and the browser caveats.

**Why the legacy chat is the default.** The Pro SPA opens a blocking SSE
cron-status stream on mount plus a burst of parallel REST calls. On
Playground's WASM worker (especially while the 38 MB Complete bundle is
still cold) that exhausts the worker's request budget: requests time out,
the worker re-spawns, the SQLite preload double-declares and the whole
instance dies ("Cannot declare class Playground_SQLite_Integration_Loader"
followed by `Aborted()`). The legacy chat only streams when the user sends
a message, so the default demo survives.

**ASCII discipline.** The seed and the mu-plugin output are deliberately
pure ASCII. Playground can truncate a streamed response mid-byte-sequence
when the worker dies, which surfaces as `Uncaught SyntaxError: Invalid or
unexpected token` on the last inline script of the page. Non-ASCII in the
seed never reaches rendered pages. (Assistant titles in the SPA's localized
config are safe regardless — `wp_localize_script` escapes them as `\uXXXX`.)

**Never inline JS in shortcode output.** `the_content`'s `wptexturize` /
entity pass rewrites raw `&&` inside a shortcode's inline `<script>` into
`&#038;&#038;` — a JavaScript syntax error that silently kills the script
(the `[ollama_status]` banner froze on "Checking..." forever; the breakage
was only visible by inspecting the rendered DOM). The banner therefore
renders a placeholder `<div>` only and enqueues its checker via
`wp_enqueue_scripts` + `wp_add_inline_script` (footer), where no content
filter can touch it.

**Verification harness** (all under `bin/`):

```bash
php bin/check-nonascii.php blueprints/ollama-demo.json   # ASCII audit
php bin/make-probe-blueprint.php                         # build probe JSON
MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.54 run-blueprint \
  --blueprint=blueprints/ollama-demo.probe.json \
  --mount-dir-before-install "F:/path/to/repo/verify-out" "/verify-out"
# then: node --check each verify-out/js/block-*.js and read
# verify-out/report.json (page/assistant/script inventory).
```

The probe appends a `runPHP` step that renders the demo page server-side
(the CLI cannot reproduce browser-only failures, but it validates that the
seed, the banner JS, and the shortcode output are all healthy).
`bin/capture-real-page.sh` additionally boots `@wp-playground/cli server`
against the blueprint to fetch the real page over HTTP — note that server
mode answers `502 WordPress is not ready yet` while the site boots, so the
first poll must allow several minutes.

---

## Credits and Attribution Tooling

### `verify-credits.mjs` / `verify-credits.sh`

Walks every shipped manifest declared in [`credits.scope.json`](../credits.scope.json)
and checks that each package (and, with `--versions`, each locked/declared
version) appears in [`CREDITS.md`](../CREDITS.md).

```bash
node bin/verify-credits.mjs                 # strict
node bin/verify-credits.mjs --versions      # also check versions
node bin/verify-credits.mjs --verbose       # per-section inventory
node bin/verify-credits.mjs --json          # machine-readable report
```

`bin/verify-credits.sh` is a compatibility wrapper around the Node script.

### `generate-credits.mjs`

Emits a merge-ready Markdown table per scope section. The output is a starting
point; `CREDITS.md` keeps the curated prose and license boundaries.

```bash
node bin/generate-credits.mjs            # writes CREDITS.draft.md (gitignored)
node bin/generate-credits.mjs --stdout   # print instead
node bin/generate-credits.mjs --json     # raw inventory
```

### `check-credits-licenses.mjs`

Fails when a strong-copyleft (GPL/AGPL) package appears in a proprietary
bundle without an explicit entry in the “Attribution Exceptions & License
Constraints” section of `CREDITS.md`. LGPL is allowed; AGPL inside the
AGPL-licensed algorave addon is allowed.

### `generate-vendor-manifest.mjs`

Regenerates `addons/pro/assets/vendor/manifest.json` (the resolved Pro vendor
tree) and verifies it with `--check`. `check-vendor-integrity.mjs` consumes
the same manifest to catch truncated copies.

---

## Other Utility Scripts

For information about screenshot capture tools, see [README-SCREENSHOT-TOOLS.md](README-SCREENSHOT-TOOLS.md).

For other development utilities, run individual scripts with `--help` flag where available.

## Places Enrichment Tools

Scripts for importing, cleaning, and enriching Places CPT data from HTTrack mirrors and APIs.

### `enrich_places.php` — Batch Geocoding

Fills missing coordinates using Nominatim (free) or Google Geocoding API.

```bash
# Configure (optional)
echo '{"batch_size":10,"limit":200,"sleep":1,"provider":"nominatim","resume":true}' > wp-content/uploads/enrich_places_config.json

# Run
wp --user=1 eval-file bin/enrich_places.php
```

### `enrich_google.php` — Google Places Enrichment

Auto-fills ratings, Place IDs, phones, and websites via Google Places API.

```bash
wp --user=1 eval-file bin/enrich_google.php
```

### `enrich_social_timed.php` — Social Link Enrichment

Searches TripAdvisor, Booking.com, and Facebook with built-in rate limiting. Requires Brave Search API key in plugin settings.

```bash
# Configure
echo '{"batch_size":8,"search_delay":2,"max_searches":24,"targets":["tripadvisor","booking","facebook"]}' > wp-content/uploads/enrich_social_config.json

# Run (resumable)
wp --user=1 eval-file bin/enrich_social_timed.php
```

### `cleanup_places.php` — Reclassify & Clean

Fixes miscategorized places, deletes non-place content, creates new type taxonomies.

```bash
wp --user=1 eval-file bin/cleanup_places.php
```

### `link_place_children.php` — Parent-Child Linking

Links child places (attractions, hotels, tales) to their parent cities by URL matching.

```bash
wp --user=1 eval-file bin/link_place_children.php
```

### `enrich_contacts.php` — Manual Contact Data

Batch-applies known phone, email, website, and social links for key locations.

```bash
wp --user=1 eval-file bin/enrich_contacts.php
```

### `enhance_final.php` — Type Fixes & Metadata

Final pass for type corrections and known metadata (ratings, websites, Google Place IDs).

```bash
wp --user=1 eval-file bin/enhance_final.php
```

## Astro App Tooling

### `vet-npm-package.mjs` — external-source vetting gate

Evidence-based adoption gate for any npm package, GitHub repository, runtime
CDN/script, font host or embed provider proposed for the Astro apps
(`examples/nvoos-astro-forge`, `examples/nvoos-astro-velocity`). Checks OSV
advisories at the resolved version, npm provenance, install scripts, licence,
release cadence, maintainers, weekly downloads and GitHub repository health.

- `PASS` → adopt.
- `REVIEW` → adopt only with an owner-approved reason in the proposal.
- `FAIL` → never adopt (advisory, deprecated, archived, install script,
copyleft in an MIT app, unlicensed, abandoned > 24 months).

```bash
node bin/vet-npm-package.mjs astro-icon astro-embed
node bin/vet-npm-package.mjs --package-json examples/nvoos-astro-velocity/package.json
node bin/vet-npm-package.mjs --strict --json <pkg>   # CI: REVIEW also fails
node bin/vet-npm-package.mjs --self-test            # offline policy fixtures
```

Optional `GITHUB_TOKEN` raises the GitHub API rate limit. Full policy and the
2026-12-04 candidate evaluation live in
`docs/project/proposals/181-astro-components-and-dependency-vetting-research.md`.

### `vet-composer-package.mjs` — Composer vetting gate

The PHP sibling of the npm gate (Proposal 186 W5). Evidence-based adoption gate
for any Composer package proposed for the plugin, a Pro toolkit or the Laravel
runtime. It evaluates Packagist advisory **ranges against the resolved
version**, so a historical advisory fixed in the latest release is not a
failure. It also checks abandoned status, install-time code
(`composer-plugin`), licence, release cadence, maintainers, monthly downloads
and GitHub repository health.

- `PASS` → adopt.
- `REVIEW` → adopt only with an owner-approved reason in the proposal.
- `FAIL` → never adopt (advisory affecting the resolved version, abandoned,
  archived, GPL in an MIT component, unlicensed, no release in > 24 months).

```bash
node bin/vet-composer-package.mjs guzzlehttp/guzzle
node bin/vet-composer-package.mjs --composer-json composer.json
node bin/vet-composer-package.mjs --strict --json <vendor/pkg>   # CI
node bin/vet-composer-package.mjs --self-test                    # offline fixtures
```

Packagist publishes monthly downloads, so the adoption thresholds are
200k/400k per month (equivalent to the npm gate's 50k/100k per week).

## Printful / ecommerce tooling

### `printful-verify.php` — read-only integration check

Run under WP-CLI with the plugin active. Never writes: no order is created, no
webhook is registered and no token is changed.

```bash
wp eval-file bin/printful-verify.php
wp eval-file bin/printful-verify.php -- --connection=conn_abc123
```

Checks the client class, the official Printful WooCommerce plugin, Remote Sites
connections, token presence (redacted), `GET /stores` (and that the configured
store id appears), `GET /webhooks`, `GET /orders` (order scope),
`GET /sync/products` on the **ecommerce** endpoint, WooCommerce shipping zones,
duplicate published SKUs and variations without a SKU. Prints one
`PASS` / `WARN` / `FAIL` line per check and exits `1` on any failure. It is the
Phase 0 definition of done in
`docs/project/proposals/185-print-on-demand-storefront-and-printful-integration-plan.md`.

The webhook receiver (`POST /wp-json/mcp-ai/v1/printful/webhook`) is registered
by the plugin itself; the tool action `register_webhook` points Printful at it,
secret included.
