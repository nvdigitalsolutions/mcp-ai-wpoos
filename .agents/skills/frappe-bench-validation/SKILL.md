---
type: Skill
name: frappe-bench-validation
description: "Frappe bench validation and hardening: verify modules, permission/settings matrices, secrets, cache/CSRF, backup/rotation drills, Playwright parity, MCP proxy hardening."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# Frappe bench validation and hardening

## When to use

- A Frappe app (whitelisted API + admin DocTypes + a small SPA) must be proven on
  a real bench, not just unit tests: install idempotency, permission matrix,
  settings validation, credential-at-rest, CSRF, rate limits, scheduler.
- A validation plan has phases such as "bench conformance", "API/security",
  "browser parity", "backup/restore", "credential rotation", "load".
- You are putting a **read-only MCP proxy** in front of a third-party MCP server
  because the host's MCP app config has no per-tool allowlist.

Not for: `bench new-app` scaffolding, Frappe core work, or production topology
(nginx/gunicorn/TLS) — that belongs in the app's deploy doc.

Related: `mcp-ai-frappe-flow-provider` (using the host as a Flow provider) and
the app's own validation plan under `docs/project/proposals/`.

## 1. Environment and command rules

- The bench is usually a container with the app bind-mounted. The compose
  service may intentionally run as **root**; interactive drills that run as
  `frappe` then cannot kill root-owned harness processes or remove their PID
  files. **Run the harness and the drills as the same user.**
- `bench console` is an embedded IPython shell. Piped input executes with a
  locals mapping that never becomes module globals, so a function defined in the
  script cannot see names imported at the top
  (`NameError: name 'api' is not defined`). Put checks in an importable module
  and run them with `bench execute`.
- `bench execute` calls `frappe.get_attr(...)`; if the call raises it retries
  with `eval(...)`, which then fails with a misleading `NameError` and **hides
  the real traceback**. To debug, run the module through
  `env/bin/python` with `frappe.init(site=..., sites_path=...)` +
  `frappe.connect()`.
- `bench console` does **not commit**. End scripts with `frappe.db.commit()` or
  every change rolls back.
- `bench execute` prints stdout; emit one JSON line per check with a stable
  prefix (`V1PERM`, `V1SECRET`, …) and grep it.
- `User.add_roles()/remove_roles()` save internally; saving the doc again raises
  `TimestampMismatchError`. Commit, re-read the user, replace the `roles` child
  table in one go, save once.
- Saving a doc immediately after its own `insert()` can trip
  `check_if_latest`; commit between the two.
- After `frappe.db.rollback()` in a validation loop, also
  `frappe.clear_document_cache(doctype, name)` and re-fetch the single.

## 2. Verification module pattern

One importable, **non-whitelisted** module (for example `<app>/verify.py`) with
one function per check. Full skeleton with code:
[`reference/verify-module.md`](reference/verify-module.md).

| Function | Proves |
|---|---|
| `v1_schema` | DocType metadata hash + row counts are identical across two runs; role rows are not duplicated |
| `v1_matrix` | permission matrix (manager/user/no-role), settings validation (reject + a valid control), credential preservation, cache hit/miss, scheduler stability |
| `v6_audit(limit)` | newest audit rows without message content |
| `v6_chat(message)` | one turn through the **whitelisted API path** so an audit row is written (a client-level call writes none) |

Rules that make the module trustworthy:

1. Idempotent identities with exact role sets; no passwords (the matrix only
   needs `frappe.set_user`).
2. Every mutating case ends in `rollback()`; leave the Settings single in its
   original state and commit once at the end.
3. Report booleans and a single `ok` per section, not a wall of values.
4. Never print a credential; print a length or a SHA-256 prefix.

## 3. Frappe traps (symptom → cause → fix)

| Symptom | Cause | Fix |
|---|---|---|
| A second discovery call in one request always hits upstream | `frappe.cache().get_value()` memoises a **miss** in `frappe.local.cache`; `set_value(..., expires_in_sec=)` does not clear it | read TTL keys with `get_value(key, expires=True)`; add it to the unit-test stub |
| Saving Settings with a blank password wipes the credential | `Password` field arrives as `None`; nothing restores it | in `validate()`, restore from `get_doc_before_save().get_password(...)`; Frappe skips **any** all-asterisk value as a dummy, and the ciphertext rotates on every real save |
| Restore into a fresh site: every `__Auth` secret reads empty | backup has the ciphertext but not `site_config.json`'s `encryption_key` | copy the source site's `encryption_key` into the target `site_config.json`; put it in the restore runbook |
| Two pages loading at once get one `HTTP 400` | Frappe mints the CSRF token lazily and persists it; concurrent `boot` calls race | warm `boot` once in the auth setup, and run stateful E2E with `workers: 1` |
| axe reports serious `color-contrast` on a page you did not style | the website footer ("Powered by …", `.text-muted`) | override `{% block footer %}{% endblock %}` in that page template when the footer is not product content |
| A compromised target can pivot the outbound call | `requests` follows redirects by default | `allow_redirects=False`; map `3xx` to a stable error and require the final HTTPS base URL |
| "Rotation" does nothing; the old token still works | stale fixture listener; its PID file is owned by another user, `rm` fails under `set -e`, and unauthenticated `/health` passes | don't abort on a foreign PID file, and only report ready after an **authenticated** probe accepts the new token |
| `assistant_id`/`tenant_id` accepts garbage | no shape validation | positive int32 for ids that index posts/assistants; a strict slug for tenant ids |

## 4. Drills (do them, don't document them)

**Backup/restore.** `bench backup`, `bench new-site`, `bench restore`, copy the
encryption key, compare `meta_md5` and row counts, then serve the restored site
on a spare port and fetch the app page + its bundle. Drop the scratch site.

**Credential rotation.** Mint a new upstream token, point the upstream at it,
call through the API with the old credential (expect a 4xx and an audit error
row), paste the new credential, call again (expect ok + an audit ok row), then
restore the harness. A client-level call does not audit — use the whitelisted
method.

**Load.** A dependency-free Node script (`fetch` + a worker pool) against
`features` and `chat`: p50/p95/p99, status histogram, and the point where the
per-user limiter returns `429` with `retry_after`. `bench serve` is a
development server — record its ceiling as a floor, then re-measure on gunicorn.

## 5. Browser parity against the real site

- Two Playwright projects: a static harness (fast, CI default) and a real site
  (auth setup → `storageState`, `workers: 1`, base URL from an env var).
- Warm `boot` in the auth setup so the CSRF token exists; assert the
  `X-Frappe-CSRF-Token` header on the real POST.
- Make flow assertions layout-aware: a manager shell may show tabs and a
  conversation `<select>` where a user shell shows a rail and "New chat".
- No-secret sweep: page HTML, every JSON response body, and the console.
- axe: 0 serious/critical. Keyboard path: Tab reaches the composer, Enter sends.
- Bundle hygiene: one React copy (`npm ls react`), no `.map` files, recorded
  gzip sizes.
- Full recipe: [`reference/playwright-bench-project.md`](reference/playwright-bench-project.md).

## 6. Read-only MCP proxy in front of a third-party server

When the host has no per-tool allowlist, the gate lives in the proxy: an exact
name allowlist for `tools/list` and `tools/call`, plus a read-only upstream role
as the second control. Harden the proxy itself — bounded bodies, a minimal child
environment, an upstream timeout, allowlist-before-spawn, no body logging.
Checklist and tests:
[`reference/mcp-facade-hardening.md`](reference/mcp-facade-hardening.md).

Before trusting the dependency, audit the pinned tarball (digests, install
scripts, tool annotations, transport verbs, dangerous primitives, UI resources):
[`reference/upstream-npm-audit.md`](reference/upstream-npm-audit.md).

## 7. Where Flow fits (and where it does not)

Flow is a LiteLLM-based agent/automation app that runs **inside a site**. Use it
for business events (documents, schedules, approvals) and for agent turns via
the provider contract — not to run a Docker/bench test harness.

- **Validation** belongs in CI or a CLI: bench lifecycle, fixtures, Playwright.
  Flow cannot create a bench, seed a site, or run migrations.
- **Runtime** belongs in Flow: a document event or schedule triggers an agent
  turn. Keep the model/tool loop on the host and call its chat endpoint from the
  Flow action with a credential in site config (provider wiring:
  `mcp-ai-frappe-flow-provider`).
- The useful bridge between them is a **health/verification endpoint** the
  harness already proves; Flow may call it for an operational check, but that is
  monitoring, not validation.

## 8. Checklist before calling it done

- [ ] `v1_schema` identical on two runs; roles not duplicated.
- [ ] Permission matrix matches the written table for manager/user/none.
- [ ] Every bad setting rejected with a stable message, and a valid control saves.
- [ ] Blank **and** masked credential saves preserve the decrypted secret; the
      single is a mask; the dump has zero plaintext matches.
- [ ] Cache: miss → 1 upstream hit, repeat → 0, clear → 1.
- [ ] Scheduler: two runs change only the timestamp.
- [ ] Backup restored into a scratch site renders the page and the bundle.
- [ ] Rotation produces one error audit row and one ok audit row.
- [ ] Both Playwright projects green; axe clean; no secret in any surface.
- [ ] Proxy: 401 without bearer, filtered list, refused write, `413` without
      reading, timeout recovery, child env free of host secrets.
