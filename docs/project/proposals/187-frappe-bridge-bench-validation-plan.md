# Bench & Live Validation Plan — Frappe Bridge (Proposal 187)

**Date:** 2026-12-04
**Status:** 🟡 V0–V5 complete; V6 drills executed, deployment items blocked on the host decision.
**Target:** `examples/nvoos-frappe-bridge/` (`nvoos_bridge`)
**Companions:** [Proposal 187](./187-frappe-bridge-proposal.md) · [Research](./187-frappe-bridge-research.md) · [Implementation plan](./187-frappe-bridge-implementation-plan.md) · [V7 surface scope](./187-frappe-bridge-v7-surface-scope.md) · [`docs/operations.md`](../../../examples/nvoos-frappe-bridge/docs/operations.md) · [`deploy-digitalocean-cloudflare.md`](../../../examples/nvoos-frappe-bridge/docs/deploy-digitalocean-cloudflare.md)

---

## 0. Why this plan exists

The implementation plan's record says the source is complete (M0–M5) and that the
bench run verified install, roles, CSRF, method gating, caching and rate limiting.
It also lists what is still open:

| Gate | Open item from the implementation record |
|---|---|
| **G0** | Live WordPress non-streaming chat flag unverified (SSE fallback implemented) |
| **G3** | Desk walkthrough of the Settings form JS still manual |
| **G4** | Browser parity verified against the **fixture**, never a live WordPress or Laravel site |
| **G5** | Runbook delivered; **server not deployed**; ERPNext MCP not attached |
| **G6** | Licence/compile/verify pass; **load and threat-model review pending** |

Plus the known limitations: no multi-site tenancy, no ERPNext-coexisting site, no
reverse proxy or CSP in front of Frappe, and the Playwright suite runs against a
static harness (`frontend/scripts/serve-harness.mjs`), not a real site.

This plan closes those gaps in an order where every phase produces evidence the
next phase depends on. It does **not** re-plan the app; it plans the proof.

### 0.1 What is already true (baseline, 2026-12-04)

Verified on a fresh bench today, on this machine:

- `bench init` (frappe **v15**), `install-app nvoos_bridge`, `migrate` succeed.
- `/nvoos` returns **200** and references the built bundle
  (`assets/nvoos_bridge/nvoos_bridge/assets/index-*.js` and `*.css`).
- `POST /api/method/login` works; the page requires a session (301 →
  `/login?redirect-to=/nvoos`), which is the expected auth boundary.
- Five first-boot defects were found and fixed in the local stack (root-owned
  volume, `bench init` refusing a pre-created dir, symlinked app not pip-installed,
  `apps.txt` registration, Procfile starting a missing `redis-server`).

Nothing below contradicts the implementation record; it narrows what remains.

### 0.2 Reference environment

`examples/nvoos-frappe-bridge/docker/bench-compose.yml` (added with this plan):

| Component | Version | Notes |
|---|---|---|
| `frappe/bench` | `latest` (pin before release) | Python 3.14, Node 24, bench 5.31.1 |
| Frappe | `version-15` | `bench init --frappe-branch version-15` |
| MariaDB | `11.8` | utf8mb4 |
| Redis | `8.6-alpine` ×2 | cache + queue |
| Site | `localhost` | `http://localhost:8090`, admin `admin` |

The harness is **local-only** and untracked until reviewed; pin the image digest
in V0 so a `latest` drift cannot change the result of a release gate.

---

## 1. Standards applied

| Area | Standard / source | What it constrains here |
|---|---|---|
| **Frappe testing** | [Frappe — Testing](https://docs.frappe.io/framework/user/en/testing) | Tests are `test_*.py`; run with `bench --site <site> run-tests --app nvoos_bridge`; `bench setup requirements --dev` first; `frappe.in_test` for test-only branches |
| **CSRF** | Frappe `HTTPRequest.validate_csrf_token` (`frappe/auth.py`, v15) | Only `POST/PUT/DELETE/PATCH` are checked; the token must arrive as `X-Frappe-CSRF-Token` **or** `form_dict.csrf_token`; a mismatch throws `CSRFTokenError` ("Invalid Request"); `ignore_csrf` is a site-level bypass and must be **off** |
| **Sessions / cookies** | Frappe `CookieManager` (same file) | `sid` is `HttpOnly`, `SameSite=Lax`, and `Secure` is derived from `request.scheme == "https"` — so TLS termination must preserve the scheme (`X-Forwarded-Proto`) |
| **Rate limiting** | [`frappe/rate_limiter.py`](https://github.com/frappe/frappe/blob/version-15/frappe/rate_limiter.py) v15 | Framework decorator is **IP-based by default** and keyed per `cmd`; the bridge deliberately limits **per session user** with an hourly window and `retry_after` — the plan tests the chosen semantics, not the framework default |
| **Roles / access control** | `frappe.only_for()`, Role + DocPerm model | Every whitelisted method must resolve a role; the permission matrix is tested as three identities |
| **Browser tests** | [Playwright best practices](https://playwright.dev/docs/best-practices) | Role-based locators, web-first assertions, per-test isolation, trace on first retry in CI, no third-party calls — the existing harness suite already follows this |
| **Accessibility** | [WCAG 2.2 SC 2.5.8](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html) + SC 1.4.3 | Targets ≥ 24×24 CSS px (or the spacing exception); body text ≥ 4.5:1 |
| **Security verification** | OWASP ASVS 4.0.3 — V2 Authentication, V3 Session, V4 Access Control, V5 Validation, V7 Logging, V8 Data Protection, V9 Communication, V14 Configuration | Used as the **mapping** for the M6 checklist, not as a certification claim |
| **CSRF defence in depth** | [OWASP CSRF Prevention Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html) | `SameSite` is secondary; the token check is primary; never mutate on `GET` (already enforced by `methods=["GET"]`) |

### 1.1 What the standards imply for this app

1. **`methods=["POST"]` is what turns the CSRF check on.** A state-changing method
   exposed as `GET` is not merely untidy; it is exempt from Frappe's CSRF check
   by construction. The acceptance test is therefore "a POST without a token
   fails" **and** "no state-changing method is reachable via GET".
2. **`ignore_csrf` must never be set** on a bridge site; the acceptance run reads
   the site config and asserts its absence.
3. **Per-user rate limiting is the right choice** for an authenticated portal
   behind Cloudflare: IP-based keys collapse all users of a NAT/proxy into one
   bucket, and `frappe.local.request_ip` depends on `X-Forwarded-For` trust.
   Document the choice and test two users do not share a bucket.
4. **TLS termination must forward the scheme**, otherwise `Secure` is not set on
   `sid` (Frappe derives it from `request.scheme`).
5. **Target size is a CSS contract**: 24×24 px on icon-only buttons in the chat
   composer, the assistant selector and the desk buttons the app adds.

---

## 2. Test layers and where each runs

| Layer | What it proves | Environment | Command |
|---|---|---|---|
| **L0 — no bench** | Client/error/redact/static guards, licence boundary | host or CI | `bash scripts/verify.sh` |
| **L1 — in-process bench** | Doctypes, roles, `NvoosClient`, validation, cache | `bench console` / `run-tests` | `bench --site localhost run-tests --app nvoos_bridge` |
| **L2 — HTTP bench** | CSRF, method gating, role gating, rate limit, error envelope, audit | bench + curl/pytest | `scripts/bench-acceptance.sh` (new) |
| **L3 — browser** | Parity UI, manifest flags, no-secret, a11y, CSRF header | bench + Playwright | `PLAYWRIGHT_BASE_URL=… npm run test:e2e` |
| **L4 — live targets** | Both NV oOS contracts end to end | WP base+pro and Laravel estate | manual scripted run (`scripts/live-smoke.sh`, new) |
| **L5 — deployment** | TLS, cookies, proxy, monitoring, backup/restore | droplet/Velocity-like host | runbook + drill |

L0–L3 must be green in CI; L4 is a pre-release gate; L5 is go-live.

---

## 3. Phases

### V0 — Harness and determinism (0.5 day)

**Goal:** one command brings up an identical site; one command tears it down.

- [x] Commit `docker/bench-compose.yml` + `docker/bench-entrypoint.sh` after review;
      pin `frappe/bench` by digest (`sha256:19a8ba39…`), Frappe by branch
      (`version-15`), MariaDB/Redis by tag.
- [x] Add the seed step: `scripts/bench-seed.py` creates
      `nvoos-manager@example.test` → **Nvoos Bridge Manager**,
      `nvoos-user@example.test` → **Nvoos Bridge User**, and
      `nvoos-nobody@example.test` → no bridge role, then points Settings at the
      fixture. Passwords/credentials come from `.bench-seed.env` (generated,
      gitignored), never from a committed literal.
- [x] Add `scripts/bench-reset.sh` (`down -v` + up + seed) and document the
      restore-from-dump path; `--keep-volume` restarts without dropping data.
- [x] Add `scripts/bench-acceptance.sh` — the L2 suite below, exiting non-zero
      on failure and printing a pass/fail table. The fixture lifecycle lives in
      `scripts/bench-fixture.sh` (inside the container); it uses the seeded
      credential as the fixture token so the log scan greps a unique value.
- [x] Record the reference versions in the plan when the harness is pinned.

**As built (2026-12-04):**

| Component | Version |
|---|---|
| `frappe/bench` | digest `sha256:19a8ba39322d52ab62dde69a42a74b32316562856743b88a2c8f9210517a34b2` |
| Frappe | 15.130.0 (`version-15`) |
| bench CLI | 5.31.1 |
| MariaDB | 11.8.10 (`mariadb:11.8`) |
| Redis | 8.6 (`redis:8.6-alpine`) |
| Python / Node | 3.14.10 / 24.23.0 |

**Deviations from the letters of the plan:**

1. The seeder is a standalone script run with the bench virtualenv, not
   `bench --site execute`: `execute` takes a dotted function path and cannot run
   a file. The script `chdir`s into `sites/` first because Frappe resolves its
   relative `../logs` path against the process cwd; running from `$HOME` wrote
   `/home/logs` and aborted.
2. The fixture gained `--host` and `--token`. The token flag is what makes A15
   meaningful: the credential is unique per generated `.bench-seed.env`.
3. `bench-fixture.sh` stops a stale listener with `netstat`, because the bench
   image ships neither `fuser` nor `lsof`. Without it a rerun silently reused a
   fixture started with an older token and the failure surfaced as a 401.
4. The suite runs every check and exits non-zero if any failed (rather than
   aborting at the first failure), so one run yields the whole table. The exit
   code contract is unchanged.
5. Host wrappers set `MSYS_NO_PATHCONV=1` on Windows and redirect curl output
   with the shell, not `-o /dev/null`, which Git Bash + `MSYS_NO_PATHCONV`
   cannot open.

**Exit:** a clean machine runs `bench-reset.sh` → `bench-acceptance.sh` → PASS.

**Executed 2026-12-04:** `bench-reset.sh` dropped both volumes, rebuilt the bench
(site ready in ~3 minutes), seeded it, and `bench-acceptance.sh` returned
**12/12**. The clean run exposed a sixth first-boot defect, now fixed: `bench
init` creates only `apps/frappe`, so a fresh volume had no `apps/nvoos_bridge`
and the `pip install -e` / `install-app` steps failed. `bench-entrypoint.sh` now
creates the symlink before registering the app.

**Added after the run:** **A18p** fetches `/nvoos` as a manager, asserts the
module tag is well formed and that the bundle it names returns 200. It exists
because the page rendered blank: the template carried stray closing tags inside
the script tag, so the browser never fetched the bundle, and both Playwright
lanes run against the static harness. The suite is now **13 checks**.

> **V0/V2 first-run findings (fixed):** the suite found two real defects.
> (a) `chat()` called `_rate_limit()` outside its `try`, so the 429 escaped as
> an unhandled exception — HTTP 500 with a traceback. The limiter now runs
> inside the envelope (A12). (b) `empty_message`, `message_too_long` and
> `assistant_missing` carried no HTTP status, so `_status_for()` mapped them to
> 502. They now declare `status=400` (A13).

---

### V1 — Bench conformance (1 day)

**Goal:** the implementation record's G1 claims re-proven, plus the items it left
implicit.

- [x] **Install idempotency.** `migrate` twice; schema hash and row counts of the
      three DocTypes unchanged on the second run.
- [x] **Roles exactly once.** Two `Role` rows, no `Role` duplicates after a
      second install; `before_install`/`after_install` safe to re-run.
- [x] **Permission matrix** (`bench console`, `frappe.set_user`):

      | Identity | Settings (read) | Settings (write) | Health | Audit | `chat` |
      |---|---|---|---|---|---|
      | Manager | ✓ | ✓ | ✓ | ✓ | ✓ |
      | User | ✗ (`PermissionError`) | ✗ | ✗ | ✗ | ✓ |
      | No role | ✗ | ✗ | ✗ | ✗ | ✗ |

- [x] **Settings validation matrix** — reject `http://` outside developer mode,
      userinfo in the URL, fragments, non-numeric/out-of-range assistant and
      tenant ids, missing base URL; each with a stable error code.
- [x] **Blank credential preserves the stored secret.** Read the `__Auth` hash
      before, save the form with the credential field blank, read again — the hash
      must be identical (no double encryption).
      *Measured: the ciphertext rotates on every genuine save (Fernet uses a
      random IV), so the invariant is plaintext identity, not hash identity.*
- [x] **No secret at rest in plaintext.** `tabSingles` for the Settings doctype
      contains no credential; the value lives only in `__Auth` (hashed/encrypted).
- [x] **Sanitised dump scan.** `bench --site localhost backup` → gunzip → grep for
      the test credential string; zero matches in the SQL and in `tabSingles`.
- [x] **Scheduler.** Run `nvoos_bridge.nvoos.tasks.refresh_features` and
      `check_health` manually twice; second run changes nothing but the timestamp.
- [x] **Cache.** `clear_cache` then `features` → upstream hit (fixture counter
      increments); a second `features` without clearing does not.
- [x] **Desk walkthrough (G3 residual).** Click through Settings as Manager:
      both buttons present, Test Connection updates Health, no JS console error;
      record screenshots in the run note.

**Exit (V1):** the matrix and the seven checks pass on a fresh site, twice.

#### V1 run note — 2026-12-07

Bench: `nvoos-bridge-bench-1`, sites `site-b` (WordPress profile + ERPNext) and
`localhost`, app bind-mounted from `examples/nvoos-frappe-bridge`. The checks live
in `nvoos_bridge/verify.py` (not whitelisted) and run with
`bench --site <site> execute nvoos_bridge.verify.v1_matrix`.

**Install idempotency** — `v1_schema` twice, plus the earlier `migrate` pair:
`meta_md5 7bffabcea0e701f69160b65964eb8bba`, `audit_rows 2`,
`singles {Health: 19, Settings: 21}`, `roles [Manager, User]` — identical on every
run.

**Permission matrix** — `V1PERM as_expected: true`:

| Identity | Settings read | Settings write | Health | Audit | `chat` |
|---|---|---|---|---|---|
| Manager | ✓ | ✓ | ✓ | ✓ | ✓ |
| User | ✗ | ✗ | ✗ | ✗ | ✓ |
| No role | ✗ | ✗ | ✗ | ✗ | ✗ |

**Settings validation** — `V1VALIDATION all_ok: true`, all rejected with a stable
message, plus a valid control that saves: `http` outside developer mode, missing
base URL, userinfo in URL, fragment, missing assistant, non-numeric assistant,
zero assistant, out-of-range assistant, laravel without tenant, unsafe tenant
(`../etc`), invalid backend.

**Credential** — `V1SECRET ok: true`: a blank save and a mask save both leave the
decrypted value identical; `tabSingles.value` stays a mask; `__Auth.password` is
Fernet ciphertext (`gAAAA…`) and never the plaintext. A full site backup
(7,802,417 bytes uncompressed) contains **0** matches for the seeded credential.

**Cache** — `V1CACHE ok: true` after the fix below: clear → 1 upstream hit,
second call → 0 hits, clear again → 1 hit. The fixture gained
`GET /__stats` and `POST /__reset-stats` (bearer-protected) so the hit count is
observed, not inferred.

**Scheduler** — `V1SCHED ok: true`: `refresh_features` and `check_health` twice;
only `last_checked_at` changes. Snapshot `ok`, 2 endpoints true / 2 false, 1
assistant.

**Desk walkthrough** (Manager, `http://localhost:8090/app/nvoos-bridge-settings`):
both buttons present, “Connection OK / Status: ok / Latency: 2 ms / Assistants: 1”,
Health `last_checked_at` advanced. Screenshot at `.tmp-v6/desk-settings.png`
(run artefact, not committed). The only console errors are two failed requests to
`http://localhost:9000/socket.io/` — the V0 compose has no realtime service, and
no bridge asset produced an error.

Defects found and fixed in this pass:

1. **Cache never hit within one request.** `cache.get()` called
   `frappe.cache().get_value(key)`; Frappe memoises a `None` lookup in
   `frappe.local.cache` and `set_value(..., expires_in_sec=…)` does not clear that
   memo, so a second `features()` in the same process always went upstream. Reads
   now pass `expires=True`. Regression covered by `test_client` and `V1CACHE`.
2. **`assistant_id` accepted non-numeric values.** `"abc"` saved cleanly and
   would 404 upstream. Settings now require a positive 32-bit integer (and
   `tenant_id` a safe slug) — `V1VALIDATION` covers both.
3. **`bench console` cannot host these checks.** Its embedded shell executes
   inputs with a locals mapping that never becomes the module globals, so a piped
   script's imports are invisible inside its own functions (`NameError: name
   'api' is not defined`). Hence an importable module and `bench execute`.
4. **`User.add_roles()` + `save()` tripped `TimestampMismatchError`** for a user
   created in the same transaction; the verifier now commits, re-reads and
   replaces the roles child table in one save.

---

### V2 — API and security conformance (1 day)

**Goal:** every M6 security row has an executed check, not a code reading.

- [x] **No guest surface.** Static: no `allow_guest=True` in the tree. Dynamic:
      an unauthenticated `POST /api/method/nvoos_bridge.api.chat` is rejected.
- [x] **CSRF.** As an authenticated user, `POST chat` **without**
      `X-Frappe-CSRF-Token` → rejection (`CSRFTokenError` path); **with** the token
      from `boot()` → accepted. `ignore_csrf` absent from `site_config.json`.
- [x] **Methods.** Every `methods=["GET"]` method rejects `POST`; every
      `methods=["POST"]` method rejects `GET` (405), so no state change is
      reachable via a safe method.
- [x] **Role gating over HTTP.** The three identities from V1, including a
      direct API call bypassing the UI.
- [x] **Rate limit.** `limit` requests pass, the next returns **429** with
      `retry_after`; a second user's bucket is unaffected; the window resets.
- [x] **Error envelope determinism.** Each `BridgeError` code maps to the
      recorded status and body; no stack trace, no upstream URL, no credential.
- [x] **Target validation / SSRF.** Reject `http` (production), credentials in the
      URL, fragments, non-HTTP schemes; a redirect from the target is handled per
      the documented policy.
- [x] **`X-Tenant-Id`.** Browser-supplied header is ignored; the value comes only
      from Settings.
- [x] **Audit.** `test_connection` writes one row; no message content; append-only
      (update/delete attempts rejected); the row contains no secret.
- [x] **Log scan.** After an error-path run, grep the site log and worker log for
      the credential and for the target URL's userinfo — zero matches.

**Exit (V2):** `scripts/bench-acceptance.sh` green, with the raw output attached
to the release note.

#### V2 run note — 2026-12-07

`bash scripts/bench-acceptance.sh` re-run after the V1 code changes; **13/13**:

```text
PASS A10  guest denied — boot 403, chat 403
PASS A11  role gating over HTTP
PASS A7   CSRF missing rejected — HTTP 400, audit 63->63
PASS A8   CSRF present accepted — HTTP 200, reply "Fixture reply", tool_calls ["web_search"]
PASS A9   no state via GET / no read via POST
PASS A12  rate limit + retry_after — first3=[200,200,200], 4th=429, user=200
PASS A13  error envelope deterministic
PASS A14  audit append-only, content-free
PASS A15  logs contain no credential
PASS A6b  credential encrypted at rest — singles='******' auth='gAAAAABr'
PASS A10s no allow_guest=True
PASS A17  ignore_csrf absent
PASS A18p page shell loads the bundle — page 200, bundle 200
```

No V2 code changed in this pass; the suite is the regression gate for the V1
fixes and stayed green, including the audit row count and the rate-limit window.

---

### V3 — Browser parity against a real site (2 days)

**Goal:** replace "works against the fixture" with "works against Frappe".

- [x] **Bench-backed Playwright project.** Keep the fast harness project; add a
      second project with `PLAYWRIGHT_BASE_URL=http://localhost:8090` that signs
      in once (storage state) and runs the same specs against `/nvoos`.
- [x] **Chat parity, both contracts.** Fixture target in `wordpress` mode and in
      `laravel` mode: send a turn, see the reply, see tool badges from
      `tool_calls`; a forced transport error shows the retry banner and the
      mapped message (no stack trace).
- [x] **Manifest gating.** Flip fixture flags (`media`, multiple assistants) and
      assert the corresponding UI appears/disappears; assistant selector only
      when >1 and the manifest key is true.
- [x] **CSRF from the browser.** Assert `X-Frappe-CSRF-Token` is present on the
      POST the SPA makes; a request without it fails (negative test).
- [x] **No-secret sweep.** Page source, built `assets/`, every network response
      body, and the browser console contain no seeded credential.
- [x] **Accessibility.** axe on `/nvoos` (0 serious/critical), keyboard-only path
      through composer + selector, SC 2.5.8 target size on icon-only buttons,
      contrast 4.5:1 on muted text.
- [x] **Bundle hygiene.** One React copy (`npm ls react`), recorded gzip size,
      no source map shipped.

**Exit (V3):** both Playwright projects green; the axe report and the no-secret
sweep attached.

#### V3 run note — 2026-12-07

Two projects in `frontend/playwright.config.ts`:

| Project | Target | Run | Result |
|---|---|---|---|
| `harness` | `http://127.0.0.1:4320` (static, stateful switchboard) | `npm run test:e2e` | **4/4** |
| `bench` | `http://localhost:8090` (real Frappe site) | `npm run test:e2e:bench` | **7/7** (incl. auth setup) |

The bench run signs in once through `/api/method/login`, stores `storageState` in
`frontend/.auth/administrator.json` (gitignored), warms `boot` so the session's
CSRF token exists, and then runs:

- the same smoke flow as the harness (boot, send, reply, tool badge, reload,
  conversation recall — layout-aware for the manager and user shells);
- **CSRF**: the real `chat` POST carries `X-Frappe-CSRF-Token` (asserted from the
  request headers); the negative case is V2 `A7`;
- **no-secret sweep**: page HTML and every JSON response body contain no seeded
  credential;
- **transport error**: a route-fulfilled `502 upstream_error` renders the retry
  banner and the mapped code, with no traceback or stack text in the DOM;
- **keyboard path**: `Tab` reaches the composer (≤ 25 presses), typing and
  `Enter` send a turn;
- **axe**: 0 serious/critical violations on `/nvoos`; the default rule set
  includes `target-size` (SC 2.5.8).

Both contracts were exercised against the same fixture: `wordpress` mode and
`laravel` mode (tenant `default`) — both **7/7**.

**Manifest gating** runs on the harness (the bench's manifest is upstream-owned):
a `POST /__config` switchboard flips `assistants` and `chat`; the assistant
selector appears only at >1 assistant and the composer disables when
`endpoints.chat` is false. `media` is carried in the manifest but has no UI
surface, so there is nothing to assert for it.

**Bundle hygiene:** one React copy (`react@19.2.4`, every edge `deduped`), **0**
`.map` files shipped, entry **101,220 B gzip** JS and **20,910 B gzip** CSS.

Defects found and fixed in this pass:

1. **Serious `color-contrast` violation** (`.footer-powered`, `.text-muted`) came
   from Frappe's marketing footer, not the app. `/nvoos` now overrides the
   `footer` block empty; axe is clean.
2. **Cold-session CSRF race.** Frappe mints the token lazily; two pages booting
   at once on a shared session receive different tokens and the loser gets
   `HTTP 400`. The setup now warms `boot`, and the specs run with `workers: 1`
   (the harness switchboard is shared state too).

---

### V4 — Live NV oOS targets (2 days)

**Goal:** the two contracts the product actually ships against, not a fixture.

**WordPress base+pro** (closes G0's open flag)

- [x] Stand up the Complete bundle site (local `docker-compose.yml` or an existing
      test site); create an assistant; mint an assistant credential.
- [x] Record whether non-streaming chat is available; if only streaming exists,
      record the SSE fallback path as the supported mode and update the proposal.
- [x] Settings → **Test Connection** → Health `ok`; one chat turn with a tool call;
      audit row written.
- [x] Bad credential → Health `down`, error redacted (no credential, no upstream
      body), audit records the failure.

> **Release note.** The live console runs plugin **1.2.29**, whose `/features`
> permission callback accepts cookie logins only — a credential-authenticated
> fetch returns **401**, so Health reads `degraded` on that release. The bug is
> fixed in this branch (`1.2.30`), and the bridge now degrades honestly instead
> of reporting a working target as `down`.

**Laravel estate**

- [x] Boot `docker/docker-compose.laravel.yml`, seed an estate + assistant
      credential; set Backend=`laravel` and the tenant id.
- [x] Test Connection → `ok`; one chat turn; audit row.
- [x] Confirm `endpoint_gaps` handling: a missing endpoint shows the mapped
      "not available" state rather than a stack trace.

> **Target note.** Validated against the live estate (`estate.nvoos.cloud`),
> not the local compose file — those are the two systems this stack runs on.
> The tenant id is mandatory on this account and the estate needed a provider
> credential before any turn could run; both are recorded below.

**Exit (V4):** a signed run note per target with status codes, the chat
transcript, the audit row id, and the Health transition.

#### V4 run note — 2026-12-06

Bench: `nvoos-bridge-bench-1` (Frappe v15, site `localhost`, `http://localhost:8090`),
app bind-mounted from `examples/nvoos-frappe-bridge`.

**WordPress — `https://console.nvoos.cloud` (Complete bundle 1.2.29)**

| Probe | Result |
|---|---|
| `GET /wp-json/mcp-ai/v1/features` (assistant credential) | **401** `rest_forbidden` — 1.2.29 gates on `is_user_logged_in()` |
| `GET /wp-json/mcp-ai/v1/assistants` | **200** — `12534` "Kate" (`deepseek` / `deepseek-flash`, 33 tools) |
| `POST /wp-json/mcp-ai/v1/chat` | **200**, reply text at `data.content` |
| Tool calls | `["list_mcp_tools", "semantic_content_search"]` (top-level `tool_results[].name`) |
| Test Connection | Health **`degraded`** — `capability_manifest_unavailable: credential_invalid` |
| Chat through the bridge | **ok** — audit `ciacbb1qc2` (`action=chat`, `assistant_id=12534`, tool names recorded) |
| Bad credential | Health **`down`** — `credential_invalid`, upstream body absent, token absent; audit `cl62tvpa6m` (HTTP 401) |

Live `/chat` envelope (recorded, not inferred):

```json
{
  "assistant_id": 12534,
  "data": {
    "content": "…",
    "choices": [{ "finish_reason": "stop", "message": { "role": "assistant", "content": "…" } }],
    "agentic_tool_messages": [{ "role": "assistant", "tool_calls": [{ "function": { "name": "…" } }] }],
    "model": "…", "provider": "deepseek", "usage": {}
  },
  "tool_results": [{ "name": "semantic_content_search", "role": "tool", "tool_call_id": "…", "content": "…" }],
  "cost": {}, "usage": {}, "sessionKey": "…"
}
```

Non-streaming chat **is** available (`stream: false` → `application/json`), so
G0 closes as accepted — the SSE reader stays as a fallback, not the supported
mode.

Defects found and fixed in this branch:

1. **WP `/features` ignored assistant credentials.** `permissions_check()` only
   called `is_user_logged_in()`. The plugin's authenticator is *not* wired to
   `rest_authentication_errors`, so each route resolves its own caller;
   `/chat` and `/assistants` did, `/features` did not. Fixed by running
   `WP_MCP_AI_REST_Authenticator::authenticate()` and requiring `read` on the
   resolved user, with three regression tests.
2. **Bridge assumed a top-level `reply`.** `_wp_payload()` now reads
   `data.content`, falls back to `choices[0].message.content`, and collects tool
   names from `tool_results[].name` then `agentic_tool_messages[].tool_calls`.
   Fixtures were updated from this recording.
3. **No manifest degradation.** A target that authenticates but whose `/features`
   is unreadable (401/403/404) now returns a two-endpoint fallback manifest with
   `manifest_source: "fallback"` and a `manifest_error`; Health reports
   `degraded` with the cause. 5xx/timeout still fail the probe, and a bad
   credential still drives Health to `down` through the `/assistants` liveness
   probe.

**Laravel — `https://estate.nvoos.cloud` (Laravel 12.72.0, PHP 8.3.37, tenant `default`)**

| Probe | Result |
|---|---|
| `GET /api/v1/features` | **200** — 46 endpoints, 39 `true`, 7 `false`, `endpoint_gaps: []`, contract v2 |
| `GET /api/v1/assistants` | **200** — estate was empty; "Bridge Smoke" created via `POST /api/v1/assistants` (id `1`) |
| Test Connection | **`ok`** — snapshot `ok`, 750 ms |
| Chat through the bridge | **ok** — `"pong"` (636 ms direct) |
| Audit | `kdjol46nsl` (`action=chat`, `outcome=ok`, `assistant_id=1`) |
| `endpoint_gaps` handling | 7 keys reported `false` (`chatChannels`, `contentGraph`, `database`, `docsHub`, `documentEditor`, `mediaCc`, `mediaStudio`); no exception, no stack trace |

Configuration requirements proven by the run:

- **`X-Tenant-Id` is mandatory on this account** — it owns two estates and the
  API answers **409** `tenant_required` otherwise. Set `tenant_id` in Settings.
- **The estate had no AI provider credential.** `/assistants/{id}/test` answered
  `success: true` with `reply: null` in 7 ms. Adding `DEEPSEEK_API_KEY` to
  `repo/docker/laravel/app-skeleton/.env` and running `artisan optimize` made
  the turn resolve `provider=deepseek model=deepseek-flash`. A fresh estate
  needs a provider key before any chat gate can pass.
- A first turn immediately after `artisan optimize` can exceed the bridge's
  30 s timeout while caches warm; the same call completed in 636 ms afterwards.

Signed: V4 executed 2026-12-06 against both live targets; the numbers above are
from that run.

---

### V5 — Multi-site, ERPNext coexistence, MCP (1–2 days)

- [x] **Multi-site.** Two sites on one bench, different Settings each; a turn on
      site A never reads site B's credential or cache.
- [x] **ERPNext coexistence.** Install ERPNext on the bench (or a second bench)
      and repeat the V1 role/doctype checks; no doctype or role collision.
- [x] **ERPNext MCP (M5).** Deploy a **read-only** MCP server over HTTPS; register
      it in NV oOS (Remote Site / `mcp_server`); attach it to one assistant;
      `tools/list` shows the curated read set; one read tool returns real data
      through a bridge chat turn; **no write tool** is enabled; the bridge's own
      Settings are unchanged (proves the separation).

**Exit (V5):** multi-site isolation demonstrated; MCP read turn recorded.

#### V5 run note — 2026-12-06

Bench: `nvoos-bridge-bench-1`. Site `localhost` (frappe 15.130, `nvoos_bridge`,
`erpnext` 15.128, `hrms`, `crm`, `helpdesk`, `telephony`) and a new `site-b`
(frappe + `nvoos_bridge` + `erpnext`).

**Multi-site isolation**

| | `localhost` (A) | `site-b` (B) |
|---|---|---|
| Backend / target | `laravel` · `https://estate.nvoos.cloud` | `wordpress` · `https://console.nvoos.cloud` |
| Assistant / tenant | `1` / `default` | `12534` / — |
| Credential fingerprint | `69d0bb4441d3` | `8ff123ec7009` |
| Cache sentinel write → read | `A` → `A` | `B` → `B` |
| Turn | `pong`, audit `qg4d263gta` (assistant 1) | `pong`, audit `qiplt1hm94` (assistant 12534) |
| Rows for the other site's assistant | 0 new (the two `12534` rows are the V4 ids `ciacbb1qc2` / `b91245e1og`) | **0** |

Redis shows the namespacing physically, not just at the API:

```text
_372e269cf5ac8a9a|v5:isolation:sentinel = B
_77f5e42251d79843|v5:isolation:sentinel = A
```

Gotcha: Frappe's `creation` clock and the database's `NOW()` disagreed by ~90
minutes on this bench, so a `creation > NOW() - INTERVAL` isolation check is
unreliable. Assert on row ids and `assistant_id`, not on a time window.

**ERPNext coexistence** (`site-b`)

- Apps: `frappe`, `nvoos_bridge`, `erpnext`; `bench --site site-b migrate` ran
  clean afterwards (`after_migrate` hooks executed).
- Roles exactly once: `Nvoos Bridge User` = 1, `Nvoos Bridge Manager` = 1.
- DocTypes exactly once: Settings / Audit / Health = 1 each; the `tabDocType`
  duplicate query returns none; ERPNext's `Sales Invoice`, `Customer`, `Item`,
  `Employee`, `Company` all present.
- The bridge turn in the isolation table above ran **after** ERPNext was
  installed.

**MCP (M5)**

- **Upstream:** `@hvgllc/hvgerp-mcp` 3.10.0 (MIT, 147 tools) over stdio. The
  npm packages named in `docs/erpnext-mcp.md`'s candidate list do not exist on
  the registry (`erpnext-mcp-server` 404, `erpnext-mcp` unpublished
  2026-02-04); this fork does.
- **Pinned and mirrored:** version `3.10.0`, `gitHead d02abaa…`, sha512
  `hFbKJq8…`, SLSA v1 attestation; an unmodified mirror lives at
  `github.com/nvdigitalsolutions/hvgerp-mcp` and the facade defaults to the
  pinned version, never `latest`.
- **Read-only facade:** `examples/erpnext-mcp-readonly/server.py` — Streamable
  HTTP with bearer auth, a 13-tool allowlist, and `-32602` for anything else.
- **ERPNext side:** local site seeded with 2 customers + 2 items; API user
  `mcp-reader@nvoos.local` with role `MCP Read Only` (read permissions only).
  A direct `POST /api/resource/Customer` with that key answers **403**.
- **HTTPS:** a cloudflared quick tunnel fronted the facade for the run.
- **NV oOS:** live console, assistant `13871` “ERPNext Read Smoke”
  (`deepseek` / `deepseek-flash`); the app was saved through
  `WP_MCP_AI_MCP_App_Registry::save_apps()` and
  `discover_tools()` returned exactly the 13 read tools.
- **Bridge turn** (`site-b`, assistant `13871`): reply “V5 Customer Beta, V5
  Customer Alpha”, tool call `mcp_app_erpnextread-only_erpnext_customer_list`,
  audit `6aua9errb0`.
- **Separation:** the Settings snapshot before and after the MCP setup is
  identical in every field, including the credential fingerprint
  (`2186da6211a1`).
- **Cleanup:** app removed, assistant deleted, `mcp_app_allowed_hosts` restored
  to `console.nvoos.cloud`, tunnel removed.

Environment lessons worth keeping:

1. **The MCP app config has no per-tool allowlist** (`sanitize_app_config()`
   accepts label/url/auth/token/timeout only), so a read-only guarantee must
   live in the server. Hence the facade.
2. **A Cloudflare edge dropped POSTs carrying the first 48-hex token**
   (`000`, on every HTTP version) while a truncated prefix or a `nv5_`-prefixed
   token passed. Rotate the token; do not chase the client.
3. The facade must **drain the body before a 401** (otherwise Windows resets the
   connection) and speak **HTTP/1.1 with an explicit `Connection: close`** when
   a proxying edge sits in front of it.
4. An old cURL on a Cloudways host hit `PROTOCOL_ERROR` on HTTP/2 POST to the
   tunnel; `wp_mcp_ai_mcp_app_request_args` can force `httpversion` per host if
   this recurs.

---

### V6 — Release hardening and go-live (2–3 days)

- [x] **M6 checklist with evidence.** Walk every row of §7.1 in the implementation
      plan and attach the command + output that proves it. Map each to an ASVS
      chapter for reviewers.
- [x] **Load.** A scripted profile against `chat` and `features`: ramp to the
      intended concurrency, record p50/p95 upstream latency, worker queue depth,
      Redis memory, and the point where the rate limiter engages. Set the
      documented capacity + timeouts from the measurement.
- [x] **Threat model (STRIDE).** Three boundaries: browser↔Frappe,
      Frappe↔NV oOS (credential, SSRF, redirects), NV oOS↔ERPNext MCP (tool
      surface). One mitigation per identified threat; no unowned row.
- [ ] **Deployment.** Hostname + TLS (Cloudflare proxied or origin cert),
      `X-Forwarded-Proto` preserved, `bench setup production` (nginx + supervisor)
      or the documented container topology, firewall limited to 80/443 + SSH.
- [ ] **Session/cookie verification.** From a real HTTPS response: `sid` is
      `Secure; HttpOnly; SameSite=Lax`; no `Domain`; `ignore_csrf` absent.
- [x] **Backup/restore drill.** `bench backup` → restore into a scratch site →
      `/nvoos` renders and a chat turn works. RPO/RTO recorded.
- [x] **Credential rotation drill.** Rotate per operations §4 with no downtime;
      old credential fails, new works, audit shows both.
- [ ] **Rollback.** Previous app version + previous bench state restored in a
      rehearsal; the command is in the runbook.
- [ ] **Monitoring.** Uptime on `/nvoos` and `/api/method/ping`; an alert on the
      error rate and on `Health != ok`; log retention set.

**Exit (V6):** the go-live checklist is signed; the drills were rehearsed, not
just documented.

#### V6 run note — 2026-12-07 (drills; deployment items open)

**M6 checklist (§7.1 of the implementation plan) — evidence map**

| Row | Evidence |
|---|---|
| No `allow_guest` | A10s (static), A10 (guest 403) |
| POST-only mutations | A9 (405 on every safe method) |
| Role check + low-privilege user | V1 permission matrix, A11 |
| CSRF rejected when missing | A7; browser header asserted by V3 |
| Rate limit per user | A12; V6 load profile below |
| Credential absent from every surface | A6b, A13, A15, V1 secret matrix, V1 backup grep, V3 no-secret sweep |
| `ignore_permissions` writers | `test_static_guards` allows **two** documented writers (audit + server-owned Health); the verifier no longer bypasses permissions |
| Target URL validation | V1 validation matrix (11 cases), plus the new redirect rule |
| `X-Tenant-Id` from Settings only | A11; client reads the header from Settings, never the request |
| Audit without content | A14; `audit_include_content` defaults to 0 |
| Dependency audit | CI `Dependency Vulnerability Scan` green on #8781 |
| Licence gate | `scripts/check-licence.sh` green; CI `Licence boundary intact` |

**Load profile** (site `site-b`, fixture target, `bench serve` development
server — a floor, not a production capacity claim):

| Phase | Concurrency | Requests | p50 | p95 | p99 | Statuses |
|---|---|---|---|---|---|---|
| `features` | 10 | 300 | 236 ms | 345 ms | 674 ms | 300 × 200 |
| `chat` | 5 | 130 | 1718 ms | 3549 ms | 4688 ms | 100 × 200, 14 × 429, 15 × 504, 1 × 502 |

The limiter is configured at 120/hour; every `429` carried `retry_after` in the
envelope. The `504`s are the bridge's 15 s timeout under a single-process dev
server, not a target failure — rerun the profile on gunicorn before quoting
capacity. Redis cache: **8.56 MB** used, no `maxmemory`; queue depth 0 (the V0
compose runs no RQ workers). The profile is committed as
`scripts/load-profile.mjs` (`LOAD_USER`/`LOAD_PASS`, no dependencies).

The acceptance suite was re-run after the load profile: one run returned 12/13
(a dev-server timeout immediately after the burst), the next two 13/13.

**Backup/restore drill** (`site-b` → `drill.localhost`, then dropped):

| Step | Result |
|---|---|
| `bench backup` | 804 KiB database backup in **7 s** |
| `bench new-site` | **62 s** |
| `bench restore` | **23 s** |
| Data equality | same `meta_md5 7bffab…`, audit rows, singles counts |
| Credential after restore | **unreadable (len 0)** — the fresh site had a different `encryption_key` |
| After copying `encryption_key` | credential decrypts (len 43) |
| Restored site over HTTP | `ping` 200, `/app` 200, `/nvoos` renders, bundle 200 |

**The runbook must include the encryption key.** A restore into a new site
without `site_config.json`'s `encryption_key` silently loses every `__Auth`
secret. Operations Appendix A now carries the same line and the measured drill.

**Credential rotation drill** (`site-b`, fixture restarted with a new token):

| Step | Result |
|---|---|
| Fixture rotated | new token `200`, old token `401` on `/__stats` |
| Old credential still in Settings | chat `credential_invalid`, audit `o8etmfadnp` (HTTP 401) |
| New credential saved | chat ok, audit `oajs9j7lqf` (ok) |
| Restore | fixture + Settings back to the seeded credential |

Defects found and fixed in this pass:

1. **Upstream redirects were followed.** `requests` defaulted to following up to
   30 hops, so a compromised target could pivot the call to another host. The
   client now refuses redirects (`upstream_redirect`, 502); a live estate chat
   confirmed no redirect on the real path. Regression test added.
2. **The fixture script could silently keep an old token.** A PID file written
   by another user made `rm` fail under `set -e`; the stale listener then passed
   the unauthenticated `/health` check and every “rotation” was a no-op. `stop`
   no longer aborts on a foreign PID file, and `start` now proves the listener
   accepts **this** token via `/__stats` before reporting ready.

**Still open (blocked on the deployment decision):** hostname + TLS, cookie
`Secure`/HSTS verification, rollback rehearsal against a released version, and
uptime/Health alerting. The open decision is unchanged: rebuild the existing
droplet `157.230.243.230` (plain HTTP, default admin) or remediate it; the runbook
for both is in `deploy-digitalocean-cloudflare.md`.

---

## 4. Acceptance matrix (the "one page" version)

| ID | Check | Layer | Pass condition |
|---|---|---|---|
| A1 | Fresh install + migrate twice | L1 | second run changes nothing |
| A2 | Roles exactly once | L1 | 2 rows, no dupes after re-install |
| A3 | Permission matrix | L1/L2 | table in V1 matches |
| A4 | Settings validation | L1 | every bad input rejected with a stable code |
| A5 | Blank credential keeps secret | L1 | decrypted value identical (ciphertext rotates) |
| A6 | No plaintext secret at rest | L1 | `tabSingles` + backup grep clean |
| A7 | CSRF missing → rejected | L2 | CSRF error, no state change |
| A8 | CSRF present → accepted | L2 | 200 + expected body |
| A9 | No state change via GET | L2 | 405 for every POST-only method |
| A10 | Guest denied | L2 | no `allow_guest`, request rejected |
| A11 | Role gating over HTTP | L2 | User/Manager matrix matches |
| A12 | Rate limit + retry_after | L2 | 429 at limit, per-user buckets |
| A13 | Error envelope deterministic | L2 | status+code per variant |
| A14 | Audit append-only, no content | L2 | update/delete rejected |
| A15 | Logs contain no secret | L2 | grep clean |
| A16 | Chat end-to-end, both contracts | L3/L4 | reply + tool badge |
| A17 | Manifest gating | L3 | element visibility follows flags |
| A18 | No secret in browser surfaces | L3 | source/assets/network/console clean |
| A19 | axe 0 serious/critical | L3 | report attached |
| A20 | Target size 24×24 | L3 | no undersized adjacent targets |
| A21 | WP live smoke | L4 | Health ok + turn + audit |
| A22 | Laravel live smoke | L4 | Health ok + turn + audit |
| A23 | Multi-site isolation | L4 | no cross-site read |
| A24 | ERPNext coexistence | L4 | no collisions |
| A25 | MCP read tool through chat | L4 | data returned, no write tool |
| A26 | Load profile recorded | L5 | capacity + timeouts documented |
| A27 | TLS/cookie/scheme | L5 | `Secure` set; scheme preserved |
| A28 | Backup/restore + rotation drills | L5 | rehearsed, recorded |

---

## 5. CI plan

| Trigger | Jobs |
|---|---|
| **PR** | `verify.sh` (licence, compile, unit, fixtures, frontend unit/build) — exists. Add `bench-acceptance` (docker compose up, seed, `run-tests`, L2 script) |
| **Nightly** | Full bench + both Playwright projects + axe |
| **Pre-release** | V4 live WordPress + Laravel smoke, V6 drills |

The bench job is ~8–10 minutes cold with a cached image; use a compose cache and
pin the image so a `latest` bump cannot silently change a release gate.

---

## 6. Risks

| Risk | Likelihood | Mitigation |
|---|---|---|
| Frappe 15 vs 16 drift (`frappe/bench:latest` ships Python 3.14) | High | Pin branch + image digest in V0; run the acceptance script against both before release |
| Fixture contract drifts from live NV oOS | Medium | V4 records live shapes; update fixtures from the recording, not from memory. **Materialised in V4** — `/chat` replies live at `data.content` with tool names in `tool_results[].name`, not a top-level `reply`; the client and fixtures were corrected from the recording |
| Rate-limit semantics diverge from framework expectations | Medium | Document per-user choice; test two-user isolation (A12) |
| Cloudflare/proxy hides client IP → audit gaps | Medium | `use_x_forwarded_for` + trusted proxy config; assert the audit IP is the client's |
| `bench start` is a dev server | High | Production uses `bench setup production`; the runbook must not reuse the compose entrypoint |
| Secret leaks through error text or logs | Medium | A6/A15 green before live targets; redaction tests already exist |
| Non-streaming only | Accepted | Documented; SSE fallback recorded in V4 |
| Multi-site credential bleed | Low | A23 on every release |

---

## 7. Open decisions

1. **Release environment:** the current droplet (`157.230.243.230`, plain HTTP) or a
   fresh host built from the runbook? The droplet has a default admin password and
   no TLS; rebuilding is cheaper than remediating. See also
   [V7 surface scope](./187-frappe-bridge-v7-surface-scope.md) if more of the
   console is wanted inside Frappe — that is a product change, not a validation
   task, and it is priced separately.
2. **Primary contract:** WordPress-first or Laravel-first? It decides which live
   target gates the release and which one is "also tested".
3. **Streaming:** confirm non-streaming is acceptable for v1 (it is, per the
   proposal) so G0's open flag can be *closed as accepted* rather than chased.
4. **Multi-tenancy:** one Frappe site per NV oOS estate, or one site with a tenant
   selector? V5 assumes the selector model already implemented in Settings.

---

## 8. Sequence and effort

| Phase | Days | Depends on |
|---|---|---|
| V0 Harness | 0.5 | — |
| V1 Bench conformance | 1 | V0 |
| V2 API/security | 1 | V1 |
| V3 Browser parity | 2 | V1 (V2 for the CSRF negative test) |
| V4 Live targets | 2 | V2, V3 |
| V5 Multi-site / ERPNext / MCP | 1–2 | V4 |
| V6 Release hardening | 2–3 | V4, V5 |
| **Total** | **9.5–11.5** | |

V1–V3 are the value-dense block: they turn "source implemented" into "verified on
a bench", which is the line the README and the implementation record are missing.

---

## 9. Definition of done

- Every row of §4 has an attached artifact (log, screenshot, or JSON) in the
  release note.
- The implementation plan's gate table reads: G0 closed (accepted or fixed), G3
  walked, G4 live, G5 deployed + MCP attached, G6 load + threat model done.
- `README.md` and `docs/operations.md` no longer say "bench validation pending".
- The droplet (or its replacement) serves HTTPS with a rotated credential, a
  verified cookie, and a rehearsed restore.
