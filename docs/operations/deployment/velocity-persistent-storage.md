# Cloudways Velocity — Persistent Storage Folder (Deployment Cleanup, Dec 2026)

Cloudways changed how Velocity Git deployments handle files on the server:

- **Before:** deployments added new/changed files but never removed files that
  left the Git repo. Leftovers could shadow routes or conflict with new builds.
- **Now:** every deployment makes the app directory match the connected branch
  **exactly**. Any file on the server that is not part of the repo — user
  uploads, runtime data, files added/uploaded directly on the server — is
  **deleted during deployment**.
- **Protection:** set **one persistent storage folder per application** under
  the app's deployment settings. That folder and everything inside it is left
  untouched by deployments. Files inside the persistent folder are not updated
  from code, so keep code out of it.

> **Action:** before your next deployment, check the app against the table
> below. If the app stores anything outside Git, set the folder that contains
> it as the persistent storage folder in Velocity. Back up the folder first.

## Per-app assessment

| App | Mirror repo | Runtime files on disk | Persistent storage folder |
|---|---|---|---|
| Helpdesk (`examples/nvoos-helpdesk-velocity`) | `nvoos-helpdesk-velocity` | **Yes — all app data:** `data/store.json` (users, sessions, tickets, messages, audit, outbox) + `data/uploads/` (attachments). Default is `<app root>/data`, override with `NVOOS_HELPDESK_DATA_DIR` | **Required: set `data`** (or the folder `NVOOS_HELPDESK_DATA_DIR` points at). Grouping store + uploads under one folder works with the single-folder rule. Without it, every deploy wipes the workspace and attachments |
| Funiq Payload admin (`examples/funiq-bridge-velocity`) | `nvoos-funiq-velocity` | **Yes — uploaded media** stored on local disk by Payload (`upload.staticDir` in the vendor Payload config under the app tree); PostgreSQL holds structured data | **Required if local-disk uploads are used:** set Payload's upload directory as the persistent folder. Preferred long-term fix: switch to the S3/R2 storage adapter (`@payloadcms/storage-s3`) so uploads are outside the deploy tree |
| Astro storefront (`examples/nvoos-astro-velocity`) | `nvoos-astro-velocity` | **Optional:** durable design state file (`NVOOS_MCP_STATE_FILE`, off by default — token overrides / runtime themes / snapshots). Media and uploads are proxied to WordPress (`/media/*`), not stored on the app | **Action only if `NVOOS_MCP_STATE_FILE` is set:** keep the file in a dedicated folder (e.g. `data/` or `.nvoos/`) inside the app root and set that folder as the persistent folder. Otherwise the state file is deleted on deploy and design state resets to process-local |
| Media worker (`addons/media-worker`) | `mcp-ai-wpoos-media-worker` | **Optional:** scratch temp files (`os.tmpdir()` / `TEMP_ROOT`, ephemeral by design); optional hot-reloaded `PROVIDER_KEYS_FILE` JSON | **No persistent folder required** for normal operation (stateless; Redis queue). If `PROVIDER_KEYS_FILE` is used on Velocity, put the JSON file in the persistent folder — or better, use the `SITE_PROVIDER_KEYS` / `SITE_PROVIDER_KEYS_<SLUG>` env vars (env is unaffected). Do not put scratch temp in the persistent folder |
| MCP gateway (`addons/mcp-gateway`) | `nvoos-mcp-gateway` | **No durable state** — stateless; quotas/ring buffer are in-memory; optional `POLICY_FILE` is read at boot | **No persistent folder required.** If `POLICY_FILE` is used, keep the policy file tracked in the repo (it then deploys like code) or use inline `GATEWAY_POLICY`; a file added only to the server will be deleted on deploy |
| WordPress gateway (`addons/mcp-wordpress-gateway`) | `nvoos-mcp-wordpress` | **No** — stateless | None required |
| Service Exchange (`examples/nvoos-service-exchange`) | `nvoos-service-exchange` | **Advisory only:** `data/jobs.jsonl` event stream (`EXCHANGE_JOBS_FILE`). Estate state is in-memory and re-derived from provider probes | None required. If you want the advisory event log to survive deploys, set `data` as the persistent folder (or point `EXCHANGE_JOBS_FILE` into it) |
| Complete Console (`examples/nvoos-complete-velocity`) | `nvoos-complete-velocity` | **No** — static SPA bundle + stateless BFF proxy (in-memory caches) | None required |
| Schedule Anything (`examples/schedule-anything-velocity`) | `nvoos-schedule-anything-velocity` | **No** — static SPA bundle + stateless proxy | None required |
| Pro SPA (`examples/nvoos-pro-spa-vite`) | `nvoos-pro-spa-standalone` | **No** — static server + proxy; connection credentials live in browser `localStorage` | None required |
| Forged sites (`examples/nvoos-astro-forge` / `nvoos-forge-sites`) | per-`site/<name>` branch | **No** — static or managed built artifact; forms go to the WP bridge or Turnstile secret in env | None required |

## Checklist

1. **Helpdesk:** set the deployment's persistent storage folder to `data` (or
   the folder in `NVOOS_HELPDESK_DATA_DIR`) **before the next deploy**. Back up
   `data/store.json` + `data/uploads/` first. Verify after deploy:
   `GET /api/ready` → ready and existing tickets/attachments still present.
2. **Funiq:** find the media collection's `upload.staticDir` in the Payload
   config (private `nvoos-funiq-pwa` source) and set that directory as the
   persistent folder — or complete the S3/R2 adapter migration. Back up the
   uploads directory first and verify an uploaded `/media/*` file survives a
   redeploy.
3. **Astro storefront:** if `NVOOS_MCP_STATE_FILE` is set, confirm the path is
   inside the persistent folder (set a dedicated folder such as `data` as the
   persistent folder and point the env var inside it). Verify a token/theme
   override survives a deployment.
4. **Media worker:** if `PROVIDER_KEYS_FILE` is set, move it into the
   persistent folder or migrate to `SITE_PROVIDER_KEYS*` env vars. Scratch
   temp being wiped on deploy is expected.
5. **Gateway / Exchange / consoles / forge sites:** no change needed; leftover
   files are now cleaned automatically on deploy. Make sure any runtime-edited
   policy file is tracked in Git.
6. **Never** place code inside the persistent folder — deployments will not
   update it. One persistent folder per app; group related data folders under
   one parent.
