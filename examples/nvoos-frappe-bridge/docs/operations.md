# Operations

Install, configure, rotate and troubleshoot the bridge. All commands assume a
Frappe bench and the `nvoos_bridge` app.

**Deploying to production:** see
[`deploy-digitalocean-cloudflare.md`](deploy-digitalocean-cloudflare.md) for the
DigitalOcean + Cloudflare topology, edge rules, secrets inventory and
acceptance gates.

## 1. Install on a bench

```sh
# From the bench root. The repo folder is the app root.
ln -s <repo>/examples/nvoos-frappe-bridge apps/nvoos_bridge

bench --site dev install-app nvoos_bridge
bench --site dev migrate
```

If `bench new-app` is used on a fresh scaffold, keep the licence metadata: the
generated `pyproject.toml` must retain `license = "LicenseRef-Proprietary"`,
`license-files`, and `flit_core >=3.11`.

Verify:

```sh
bench --site dev console
```

```python
import frappe
frappe.get_doc("Role", "Nvoos Bridge User")
frappe.get_doc("Role", "Nvoos Bridge Manager")
frappe.get_single("Nvoos Bridge Settings")
```

## 2. Configure

Desk → **Nvoos Bridge Settings**:

| Field | Value |
|---|---|
| Enabled | On |
| Backend | `wordpress` or `laravel` |
| Base URL | HTTPS origin of the NV oOS target, no trailing slash |
| Assistant ID | The assistant every turn uses |
| Tenant ID | Laravel estate id (selector only) |
| Credential | Bearer token / assistant credential; blank keeps the stored value |
| Verify TLS | On outside developer mode |

Then **Test connection**. Health moves to `ok` when `/features` answers and
`endpoint_gaps` is empty.

Give people the **Nvoos Bridge User** role for chat. Give operators **Nvoos
Bridge Manager** for Settings, Health and Audit. System Manager always
overrides.

## 3. Build the frontend

```sh
cd frontend
npm ci
npm run build
cd ..
bench build --app nvoos_bridge
```

The build writes to `nvoos_bridge/public/nvoos_bridge/` (generated; ignored by
git). The `/nvoos` page reads `.vite/manifest.json`; if the bundle is absent it
shows a build message rather than a 500.

Check the assets:

```sh
curl -s -o /dev/null -w '%{http_code}\n' \
  https://<host>/assets/nvoos_bridge/nvoos_bridge/assets/<hashed>.js
```

A page that renders without styling usually means the CSS asset is 404 or the
bundle was not rebuilt.

## 4. Rotate the credential

1. Mint a new credential upstream (assistant credential or Laravel token).
2. Open Settings, paste the new value, save.
3. **Test connection**; confirm `ok`.
4. Revoke the old credential upstream.
5. Check **Nvoos Bridge Audit** for the test-connection event (no secret is
   stored).

## 5. Health and audit

- **Nvoos Bridge Health** is read-only. It is written by Test Connection and by
  the scheduler (`refresh_features` hourly, `check_health` every 15 minutes).
- **Nvoos Bridge Audit** is append-only. It stores the user, action, backend,
  assistant, tool slugs, outcome, latency and a request id. Message content is
  off by default (`audit_include_content`).
- A scheduler that never runs leaves both pages looking plausible; confirm
  `bench --site dev schedule:list` and the worker/cron setup.

## 6. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `credential_invalid` (401) | Wrong/expired upstream credential | Rotate and Test Connection |
| `tenant_required` (409) | Laravel target rejected the estate selection | Set the correct Tenant ID; it is a selector, not a grant |
| `rate_limited` (429) | Upstream limiter or the bridge's per-user limiter | Wait for `retry_after`; raise `rate_limit_per_hour` if appropriate |
| `unreachable` / `timeout` | DNS, TLS, firewall or a slow provider | Check the base URL, certificate and `request_timeout` |
| `/nvoos` shows "not built yet" | No Vite bundle | Build the frontend and `bench build` |
| Page renders unstyled | CSS asset 404 | Rebuild; check the manifest CSS path |
| `/nvoos` 404 | App not installed/migrated | `install-app`, `migrate`, confirm the website route |
| Settings save rejects the URL | HTTP, userinfo, fragment or bad port | Use an HTTPS absolute URL |
| Audit has no rows | Audit disabled or the DocType not migrated | Enable audit; `bench migrate` |

## 7. Uninstall

```sh
bench --site dev uninstall-app nvoos_bridge
```

Back up first: uninstall removes the app's DocTypes and their data (Settings,
Health, Audit). NV oOS data is untouched; the bridge never wrote there.

## 8. Security checklist before go-live

- [ ] No `allow_guest` endpoint; every method is role-gated.
- [ ] Every state-changing method is POST; CSRF is enforced.
- [ ] Health and Audit are read-only in the UI; the audit is append-only.
- [ ] The credential is a Password field; no secret in logs, boot, audit or the
      built bundle.
- [ ] `scripts/check-licence.sh` passes.
- [ ] A `Nvoos Bridge User` cannot read Settings, Health or Audit.
- [ ] The target is HTTPS; private ranges follow the documented exception.
- [ ] The scheduler or cron is running.

## 9. Admin tabs in the SPA

Managers get two extra tabs on `/nvoos`:

- **Health** — last snapshot, endpoint coverage, gaps, last error, plus
  **Test connection** and **Clear cache**.
- **Audit** — a paged, newest-first view of `Nvoos Bridge Audit`.

Both read manager-only methods (`health`, `settings_summary`, `audit_log`). A
`Nvoos Bridge User` gets `403` and the tabs are not rendered.

> **Register a containerised bench app in `sites/apps.json`, not only
> `sites/apps.txt`.** The frappe_docker entrypoint regenerates `apps.txt` from
> `apps.json` on restart. An app present only in `apps.txt` disappears on the
> next restart, and every request then fails with
> `DoesNotExistError: Module Nvoos Bridge not found`.

## 10. Chat conversations (browser-local)

`/nvoos` keeps conversations in the browser, not on the bench: there is no
`Conversation` DocType and the bridge is not a transcript store. NV oOS keeps
its own transcripts; the bridge only renders what this browser held.

- Storage key `nvoos_bridge.sessions.v2`, capped at 20 conversations and 50
  messages each. The rail shows the newest first; switching does not reorder it.
- A conversation is titled from its first user message.
- **Clear conversation** empties the open one but keeps it in the rail; the
  delete control (`×`) removes it. The last conversation is replaced by an empty
  one rather than leaving the rail empty.
- A user who clears site data loses the local history. That is expected; it is
  also the way to remove it.
- An older single-transcript key (`nvoos_bridge.transcript.v1`, sessionStorage)
  is migrated into one conversation on first load.

The transcript is a named `role="log"` live region, so replies are announced
without moving focus. The waiting state is `role="status"`; failures are
`role="alert"` and lead with a sentence — the raw error code stays visible as
small print for support.

## 11. Local validation bench (Docker)

The V0 harness runs the bridge on a disposable bench. It is the environment the
[bench validation plan](../../../docs/project/proposals/187-frappe-bridge-bench-validation-plan.md)'s
L1/L2 layers execute against; it is **not** a production topology (see
[`deploy-digitalocean-cloudflare.md`](deploy-digitalocean-cloudflare.md) for
that).

| Piece | File |
|---|---|
| Compose stack: bench, MariaDB 11.8, Redis ×2 | `docker/bench-compose.yml` |
| First-boot bootstrap: `bench init`, site, app, bundle | `docker/bench-entrypoint.sh` |
| Seed: three identities + Settings | `scripts/bench-seed.py` |
| Reset: `down -v` → `up` → seed | `scripts/bench-reset.sh` |
| L2 acceptance suite | `scripts/bench_acceptance.py`, run by `scripts/bench-acceptance.sh` |
| Fixture lifecycle (inside the container) | `scripts/bench-fixture.sh` |

```sh
# Full reset: drops the volumes, builds the bench, seeds it. Slow on first boot.
bash scripts/bench-reset.sh

# Restart only; keeps the bench and database.
bash scripts/bench-reset.sh --keep-volume

# Replace the generated password/credential in .bench-seed.env.
bash scripts/bench-reset.sh --rotate

# Seed + start the fixture + run the 13-check L2 suite.
bash scripts/bench-acceptance.sh

# Re-run against the current settings without reseeding.
bash scripts/bench-acceptance.sh --no-seed
```

Browse `http://localhost:8090/nvoos`; the Desk is `/app`. The bench admin is
`Administrator` / `admin`; the seeded identities use the password in
`.bench-seed.env`. That file is gitignored and generated on first use:

| Identity | Roles | Used to prove |
|---|---|---|
| `nvoos-manager@example.test` | Nvoos Bridge Manager | Settings/Health/Audit access, chat |
| `nvoos-user@example.test` | Nvoos Bridge User | chat only; every manager method is 403 |
| `nvoos-nobody@example.test` | none | the whole surface is denied |

### What the suite checks

| ID | Check |
|---|---|
| A6b | The credential is encrypted in `__Auth`; `tabSingles` holds only a mask |
| A7 | A POST without `X-Frappe-CSRF-Token` is rejected and writes no audit row |
| A8 | The same POST with the token succeeds and returns the fixture reply |
| A9 | Every POST-only method rejects GET; every GET-only method rejects POST |
| A10 | Unauthenticated boot/chat are rejected; no `allow_guest=True` in the package |
| A11 | The Manager/User/Nobody matrix matches over HTTP |
| A12 | Per-user rate limit: 429 + `retry_after`; a second user is unaffected |
| A13 | Empty/too-long messages are 400; bad credential 401; unreachable target 502; no traceback or secret in the body |
| A14 | The audit is append-only for a bridge user and stores no message content |
| A15 | No credential value appears in the bench or site logs |
| A17 | `ignore_csrf` is absent from `site_config.json` |
| A18p | The `/nvoos` page emits a well-formed module tag and the bundle it names returns 200 |

The suite exits non-zero when any check fails. It runs every check before
exiting so one run yields the whole table.

### Notes and gotchas

- The seeder refuses to run unless `developer_mode` is on: it creates users with
  known passwords and points the site at an HTTP fixture.
- The fixture runs **inside** the bench container on `127.0.0.1:4319`, with the
  seeded credential as its bearer token, so a unique value can be grepped for in
  the logs. `bench-fixture.sh` finds a stale listener with `netstat` because the
  image has no `fuser`/`lsof`, and it only reports ready when `/__stats` accepts
  the token it was started with — a stale instance can no longer masquerade as a
  fresh one.
- The acceptance suite temporarily edits Settings (rate limit, credential, base
  URL) and restores them in `finally` blocks. If a run is killed mid-way, rerun
  `bench-seed.py` (or `bench-reset.sh --keep-volume`) to restore a known state.
- Point the suite at a real target by setting `NVOOS_SEED_BASE_URL`,
  `NVOOS_SEED_BACKEND`, `NVOOS_SEED_ASSISTANT_ID`, `NVOOS_SEED_TENANT_ID` and
  `NVOOS_SEED_CREDENTIAL` before `bench-reset.sh` (V4 live smoke).
- A full reset re-runs `bench init` and `pip install -e`; the frontend bundle on
  the bind mount is reused, so a reset does not rebuild the UI.

## Appendix A — Backup and restore (rehearsed 2026-12-07)

```sh
bench --site <site> backup
ls sites/<site>/private/backups/          # <timestamp>-<site>-database.sql.gz

bench new-site <scratch> --db-root-password "$DB_ROOT" --admin-password "$ADMIN"
bench --site <scratch> restore "$PWD/sites/<site>/private/backups/<file>.sql.gz" \
  --db-root-password "$DB_ROOT"
```

**Carry the encryption key.** A backup contains `__Auth` ciphertext but not
`site_config.json`. Restoring into a fresh site gives it a new
`encryption_key`, so every `__Auth` secret (including the bridge credential)
reads as empty. Copy the key from the source site's `site_config.json` into the
restored site's `site_config.json` before verifying:

```sh
python - <<'PY'
import json
base = "sites"
src = json.load(open(f"{base}/<site>/site_config.json"))
dst_path = f"{base}/<scratch>/site_config.json"
dst = json.load(open(dst_path))
dst["encryption_key"] = src["encryption_key"]
json.dump(dst, open(dst_path, "w"), indent=1)
PY
```

Then verify data and the UI:

```sh
bench --site <scratch> execute nvoos_bridge.verify.v1_schema   # counts + roles
bench --site <scratch> set-admin-password <password>
# serve on a spare port and fetch /nvoos with a session cookie
```

Measured on the V0 bench: 804 KiB backup in 7 s, new site 62 s, restore 23 s,
identical metadata hash and row counts, `/nvoos` and the bundle both 200 after
the key was copied. Drop the scratch site with
`bench drop-site <scratch> --db-root-password "$DB_ROOT" --force`.

Rotate a credential with §4; the fixture-backed drill (new token 200 / old 401,
audit rows for the failed and successful turns) is recorded in the validation
plan's V6 run note.
