# Cloudways Velocity runbook

This is the one-time setup and the recurring operations checklist for the
managed Node.js deployment.

## 1. Mirror repository (owner, one-time)

The monorepo workflow `.github/workflows/sync-nvoos-helpdesk-velocity.yml`
assembles this app at the repository root and force-pushes a flat history to:

```
nvdigitalsolutions/nvoos-helpdesk-velocity
```

Steps:

1. Create the mirror repository. It can be public or private; the application
   is MIT-licensed, so a public mirror is allowed. A private mirror is still
   useful when you want to stage deployments before publishing.
2. Add a repo-scoped token as `NVOOS_HELPDESK_VELOCITY_REPO_TOKEN` in the
   monorepo secrets. Without it the workflow runs all checks, warns, and skips
   the push.
3. Run the workflow once via **Actions → Sync nvoos-helpdesk-velocity → Run
   workflow** to backfill the mirror.
4. Never commit to the mirror. It is force-pushed on every sync.

## 2. Create the Velocity app

| Setting | Value |
|---|---|
| Application type | Node.js |
| Repository | `nvdigitalsolutions/nvoos-helpdesk-velocity` |
| Branch | `main` |
| Root directory | repo root |
| Entry file | `server.js` |
| Build command | `npm run build` |
| Node version | 22 LTS or newer (24 tested) |
| PM2 instances | **1** (the JSON store is single-process) |
| Persistent storage folder | **`data`** (or the folder set in `NVOOS_HELPDESK_DATA_DIR`) — required, see §5 |

`server.js` is the default Velocity entry and simply imports
`scripts/serve.mjs`. Leaving the entry at the default avoids the
`Script not found` PM2 failure mode.

## 3. Environment variables

Set these in the Cloudways panel (Velocity env values are dashboard-only):

```text
NODE_ENV=production
NVOOS_HELPDESK_TRUST_PROXY=1
NVOOS_HELPDESK_BASE_URL=https://help.example.com
# Optional: defaults to <app root>/data. Must stay inside the Velocity
# persistent storage folder (see §5).
NVOOS_HELPDESK_DATA_DIR=<path to persistent data folder>
NVOOS_HELPDESK_DEMO=0
NVOOS_HELPDESK_SECURE_COOKIES=1
NVOOS_HELPDESK_WEBHOOK_URL=https://example.com/nvoos-helpdesk
NVOOS_HELPDESK_WEBHOOK_SECRET=<long random secret>
NVOOS_HELPDESK_AI_BASE_URL=https://api.openai.com/v1
NVOOS_HELPDESK_AI_API_KEY=<provider key>
NVOOS_HELPDESK_AI_MODEL=gpt-4o-mini
NVOOS_HELPDESK_RETENTION_DAYS=730
```

- `PORT` is injected by Velocity. Do not hardcode it.
- Behind Velocity, `TRUST_PROXY=1` is required for correct client IPs and
  Secure-cookie detection via `X-Forwarded-Proto`.
- Do **not** enable demo mode in production: it seeds known credentials.

## 4. First boot

1. Open the app host. The first-run screen asks for workspace name, admin name,
   email and password.
2. The password must be at least 10 characters and must not contain the email
   local part.
3. Sign in, then:
   - Review **Settings → SLA policy** (timezone, working week, holidays,
     targets).
   - Add real people under **People & teams**.
   - Create at least one real custom view.
   - Publish two or three knowledge-base articles.
4. Delete or ignore demo data only if demo mode was ever enabled.

## 5. Persistence and backups

Default data directory: `<app root>/data`.

```
data/store.json     # users, sessions, tickets, messages, audit, outbox
data/uploads/       # attachment bytes
```

- **Velocity deployments now make the app tree match the Git repo exactly and
  delete every file that is not in the repo.** This includes `data/store.json`
  and `data/uploads/`. Before the next deployment, set **`data`** (or the
  folder `NVOOS_HELPDESK_DATA_DIR` points at) as the **persistent storage
  folder** in the app's Velocity deployment settings.
- Only one persistent storage folder can be set per application; it covers all
  subfolders, so keeping both `store.json` and `uploads/` inside `data/` works.
  Files inside the persistent folder are not updated from code during
  deployment — never put code there.
- For stronger durability, point `NVOOS_HELPDESK_DATA_DIR` at a mounted volume
  or another folder and set that folder as the persistent storage folder.
- Back up the entire directory on a schedule and before every deployment. A
  consistent backup is the directory after a quiet moment; if you need hot
  backups, snapshot the filesystem rather than copying files individually.
- Restore: stop the app, replace the directory, start the app. The store fails
  closed on corruption instead of resetting.

## 6. Health and monitoring

| Endpoint | Expectation |
|---|---|
| `GET /api/health` | `200 { status: "ok" }` (liveness) |
| `GET /api/ready` | `200 { status: "ready" }` (data dir writable) |

Monitor at least:

- HTTP 5xx rate and p95 latency.
- `/api/ready` from an external probe.
- Disk usage of the data directory.
- Webhook outbox pending count (admin UI → Audit & outbox) if configured.
- PM2 restarts (a restart loop means a boot error or an unwritable data dir).

## 7. Upgrades and rollback

1. Merge to the monorepo; the sync workflow runs lint, tests, build and smoke,
   then force-pushes the mirror.
2. If Velocity auto-deploy is enabled, the push triggers a deployment. If not,
   pull in the Cloudways Git panel.
3. Verify:
   ```bash
   curl -fsS https://<host>/api/health
   curl -fsS https://<host>/api/ready
   curl -sI https://<host>/ | grep -i content-security-policy
   ```
4. Rollback: redeploy the previous mirror commit or restore the previous data
   directory. Schema changes are additive; keep a backup before every upgrade.

## 8. Custom domain and TLS

- Add the domain in Cloudways and issue the certificate there.
- Set `NVOOS_HELPDESK_BASE_URL` to the final HTTPS origin and restart.
- `Strict-Transport-Security` is emitted only on HTTPS and starts at one day;
  raise it after verifying there is no mixed content.
- The app sets no CORS headers; the domain must serve both the UI and the API
  on the same origin.

## 9. Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| `502` at the edge | PM2 process not listening, or boot crashed | Check PM2/Node logs, then `/api/health` on the app host |
| `Script not found: …/server.js` | Entry file changed or artifact incomplete | Set Entry to `server.js`; ensure the mirror has `server.js` and `scripts/` |
| Login says “Security token missing or expired” | Cookies blocked, or app accessed over a different origin than `BASE_URL` | Serve over HTTPS on the configured origin; check proxy settings |
| Redirected to login after every click | Session cookie not persisting | `TRUST_PROXY=1`, correct `BASE_URL`, no conflicting domain cookie |
| Data disappears after deploy | Velocity deployment deleted untracked files — the data folder is not set as persistent storage | Set `data` (or the `NVOOS_HELPDESK_DATA_DIR` folder) as the persistent storage folder in Velocity deployment settings, then restore the backup |
| Attachments 404 | Uploads directory missing or the ticket was merged/moved | Restore `data/uploads/`; check the attachment's ticket access |
| Build serves an old UI | Build step skipped and `dist/` is stale | Run `npm run build` or remove `dist/`; Velocity build command is `npm run build` |
| Webhook retries exhaust | Receiver down or signature rejected | Inspect **Audit & outbox**, verify the shared secret and timestamp tolerance |
| AI draft returns `501` | Base URL/key not configured | Set both variables and restart |
| Dashboard empty | No tickets in the selected range | Switch range or create a test ticket |

## 10. Security operations

- Keep the admin list short; every admin can change SLA policy and export data.
- Rotate the webhook secret and AI key on a schedule and after staff changes.
- Export audit logs before long retention windows.
- Review `Audit & outbox` for failed logins and unexpected exports.
- Never run two app instances against the same data directory.
- If the app is internet-facing and abused, add an edge rate rule for
  `/api/v1/login` and `/api/v1/uploads` in addition to the in-process limits.
