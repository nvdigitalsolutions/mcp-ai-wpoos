# Shared-mirror deploy (branch per site, 2026-11-06)

Extracted from the skill body on 2026-11-26 to stay under Zed load limit.


Owner decision: forged client sites deploy through ONE private mirror repo
(`nvdigitalsolutions/nvoos-forge-sites`) — one `site/<name>` branch per
client, built `dist/` at the branch ROOT (force-pushed, flat; `main` holds
only the README clone anchor). Velocity apps connect the mirror and select
Branch = `site/<name>` (Root directory = repo root — Velocity supports
per-app Branch + Root Directory per the official deployment docs). Never
commit generated sites into the monorepo: `sites/<name>.json` profiles are
the only committed artifact per site.

- **Forge:** `deploy`/`deploy-config` gain `--mirror-repo <owner/repo>` +
  `--site-branch <branch>` (paired, validated). Mirror mode emits
  `scripts/mirror-push.mjs` next to the workflows (single template in
  `lib/deploy-config.ts` `mirrorPushScript()` — orphan-branch checkout +
  force push; the workflow and the CLI run the SAME emitted file, no
  drift). `deploy --mirror-repo` skips repo creation and mirrors a prebuilt
  `dist/` (operator staging path; needs `GITHUB_TOKEN`). Legacy velocity
  shape (per-site repo, `deploy` branch under `site/`) is unchanged.
- **Monorepo pipeline:** `.github/workflows/forge-sites.yml` — push on
  `sites/**`/templates/libs, `workflow_dispatch` (`site` input), and
  `repository_dispatch` `nvoos-forge-content-changed` (bridge-fired; HMAC
  verified by the committed `.github/forge/verify-dispatch.mjs`, generated
  by `emitDeployConfig`). Per site: scaffold → deploy-config → build →
  mirror-push. Unset `NVOOS_FORGE_MIRROR_*` secrets degrade to build-only
  (never a red job). Needs repo variable `NVOOS_FORGE_MIRROR_REPO` +
  secrets `NVOOS_FORGE_MIRROR_URL`/`_TOKEN`, `FORGE_WEBHOOK_SECRET`.
- Full runbook + research: `docs/project/proposals/114-shared-mirror-deploy-addendum.md`.
- **Adding a client site:** seed the branch on the mirror —
  `gh api repos/nvdigitalsolutions/nvoos-forge-sites/git/refs -f ref=refs/heads/site/<name> -f sha=<main sha>`
  (read the sha via `gh api …/git/refs/heads/main --jq .object.sha`) — commit
  `sites/<name>.json`, merge → the workflow mirrors on the next run. The
  mirror's `main` README lists the convention (update it via the
  `contents` API PUT — base64 content + the current file `sha`).

### Dispatch topology (2026-12-07)

`repository_dispatch` runs a workflow **only from the repository's default
branch**. The mirror repo's `main` is a README-only clone anchor, so pointing
the bridge at `…/nvoos-forge-sites/dispatches` matches nothing and the
rebuild never fires. Two working topologies:

- **Monorepo `forge-sites.yml`** (default branch of `mcp-ai-wpoos`): the
  profile MUST be committed at `examples/nvoos-astro-forge/sites/<name>.json`.
  The workflow scaffolds a fresh temp project, so a site with hand-patched
  frontend files cannot use this path without re-applying them.
- **Per-site source repo** (the generated `deploy.yml` + `rebuild.yml` on its
  default branch): push the actual built frontend, emit the pipeline with
  `--mirror-repo … --site-branch site/<name>`, and dispatch there. This is the
  right choice when the frontend is hand-tuned — the build uses the checked-in
  source, and the mirror branch still receives the artifact.

The bridge sends `client_payload.site` as the WordPress **host**
(`wp_parse_url(home_url())`, e.g. `client.com`), while the monorepo
workflow treats it as a `<name>.json` stem — a `cms.` host never matches its
profile (latent mismatch; per-site repos are unaffected).

**Workflow build env (fixed 2026-12-07):** the generated Build step used to
set only `ASTRO_SITE`, so a dispatched rebuild fetched protected WooCommerce
routes with empty keys (HTTP 401). `resolveBuildEnv(profile)` now derives
`WP_SITE_URL` (the CMS origin, not the public origin) plus
`WP_WC_CONSUMER_KEY`/`_SECRET` for any `authMode: 'wc-consumer'` collection;
`deploy.buildEnv` overrides or adds entries. Secret entries emit
`${{ secrets.NAME }}`, never values. A profile may not shadow `ASTRO_SITE`
or `FORGE_BUILD_ID`.

**Token scope:** one fine-grained PAT with **Contents: write** on the
dispatch-target repo and on the mirror repo serves both the bridge's
`rebuild_token` and the source repo's `VELOCITY_MIRROR_TOKEN`. The gh keyring
token is not read by `forge deploy` and should not be pasted into the WP DB.

**Verifier contract (fixed 2026-12-07):** `client_payload.type` is the change
kind (`content` / `option` / `term`), NOT the dispatch event name. The
workflow passes `github.event.action` (the repository_dispatch event type) as
`DISPATCH_EVENT`, and the emitted `verify-dispatch.mjs` requires it and fails
closed when absent. Before the fix a genuine bridge dispatch was rejected
with `unexpected event type "content"`; the unit test had put the event name
in `type`, masking it. A signed live dispatch now reports
`verify-dispatch: signature verified.`

**Cutover artefacts:** the scaffold gitignore gate now requires `bridge/`
and `verify-artifacts/` (added 2026-12-07); a project scaffolded earlier must
add them by hand before its first commit, or the bridge zips and verification
snapshots land in the source repo.
- **Operational learnings (2026-11-06, first live mirror push):** the
  Windows self-hosted runner's `npm install` phase runs ~15 min — a quiet
  job is NOT a hang, check `gh run view <id> --log` before touching code.
  The WCAG scaffold warnings fix in the PROFILE, not the template: the
  TOP-LEVEL `tokens` keys are the `--forge-*` names minus the prefix (`ink`,
  `muted`, `line-strong`, …) — a `design.tokens` block does NOT exist and is
  silently ignored (the merge is `defaults ← designToTokens(design) ←
  profile.tokens`). Pick values from the source's own unassigned pool that
  PASS — the audit's one-size suggestion (same dark color for all three)
  flattens hierarchy, `#505050` muted and `#666666` line-strong both clear
  4.5:1/3:1 and keep it. GitHub intermittently rejects the orphan force
  push with `remote: fatal error in commit_refs` — the emitted script
  retries 3× with a 5s `Atomics.wait` sleep (cross-platform). Mirror CI
  secrets on the monorepo:
  `NVOOS_FORGE_MIRROR_URL` + `NVOOS_FORGE_MIRROR_TOKEN` + variable
  `NVOOS_FORGE_MIRROR_REPO` — set via `gh auth token | gh secret set …` so
  the token never lands in a transcript. A prebuilt local `dist/` stages
  instantly: run the generated `scripts/mirror-push.mjs` with `MIRROR_URL`/
  `MIRROR_TOKEN`/`SITE_BRANCH` env.
- **A `Forge Sites` job stuck `queued` with `runner: null` is an OFFLINE runner,
  not a failure (2026-12-20).** The workflow needs `[self-hosted, forge-builder]`;
  the only matching runner is `forge-builder-windows` at
  `F:/GITHUB/actions-runner` on the dev box. Check before touching code:
  `gh api repos/<o>/<r>/actions/runners --jq '.runners[]|{name,status,busy}'`
  — `status:offline` = the machine is not running the listener. There is no
  installed Windows service here (a `sc query actions.runner.*` returns 1060);
  the runner was started with `run.cmd`, so it **stops on reboot/logoff**.
  Start it detached: `powershell Start-Process -FilePath 'F:/GITHUB/actions-runner/run.cmd'
  -WorkingDirectory 'F:/GITHUB/actions-runner' -WindowStyle Hidden` (the
  `Runner.Listener` process appears within ~8s, GitHub flips to `online`, the
  queued job resumes). Config lives in `F:/GITHUB/actions-runner/.runner`
  (agent `forge-builder-windows`); `run.cmd` restarts itself on exit code 1.
  To survive reboots, reinstall as a service (`config.cmd --service`), not run.
- **A failed site never republishes — live stays on the old build.**
  `verify-deploy-tree` exiting 1 (e.g. missing `/media/` proxy) fails that site
  in the run, the mirror branch (`site/<name>`) is NOT pushed, and the live
  site keeps serving the previous build. Confirm which build is live via the
  page's `forge-build` meta before blaming a merge/deploy. The failure prints:
  `verify-deploy-tree: the BFF is incomplete:` / `- media proxy: 404 HTML —
  the route is missing from this build (GET /media/__forge_probe__.png)`. A
  related common warning is `assets.dead-cms-path [<cms>/wp-content/...]` for a
  `hello-world` post referencing a CMS asset not localized under `/media/` —
  localize it in the profile. Also `The collection "products" does not exist`
  and element-surface contrast failures are warnings, not run-failure.
- **The media-proxy probe 404s on a gated CMS (fixed 2026-12-20, #9066).**
  `verify-deploy-tree` probes `/media/__forge_probe__.png`; a CMS behind
  maintenance/coming-soon answers that missing upload with `404` + `text/html`.
  The media proxy now turns any upstream `>= 400` `text/html` into a clean
  `404 text/plain` (no-store), so a *real* missing route is still `404 HTML`
  and a gated CMS is a plain 404. If you still see `media proxy: 404 HTML — the
  route is missing`, the route itself is absent, not the CMS gate.
- **A Places preset build overwrites the blog template's `src/lib/cache-keys.ts`.**
  That generated helper must export **both** `hashKey` and `entryKey` — the
  `posts/products/[slug]` entry routes import `entryKey`. If it is missing the
  Vite build fails with `MISSING_EXPORT "entryKey" is not exported by
  "src/lib/cache-keys.ts"` (fixed #9067; assert it in the places scaffold test).
- **`forms.turnstile.action` in a profile must be `nvoos_forge_form` or omitted.**
  The bridge pins the Turnstile action (`class-nvoos-forge-bridge-forms.php:
  verify_turnstile`), so `"action": "contact"` is refused at scaffold time
  ("not accepted by the bridge"). Omit the field — the scaffold defaults it to
  `nvoos_forge_form` (`scaffold.ts`, `action ?? 'nvoos_forge_form'`) (fixed
  #9068).
- **A `push` builds `site/<name>-preview`; production needs a dispatch, and the
  dispatch must target `alpha-working`.** A merge to `alpha-working` writes the
  preview mirror branch only. Promote with `gh workflow run "Forge Sites" --ref
  alpha-working -f site=<name> -f preview=false` — without `--ref` the workflow
  runs the **default branch** (`main`), which may lack the fix you just merged
  (`main` was behind `alpha-working` on #9066). Verify the probe run's
  `headSha` matches the merged commit before trusting the deploy.
  Without `--ref`, a dispatch of a site whose `sites/<name>.json` is not on
  `main` yet fails instantly with `ENOENT examples/nvoos-astro-forge/sites/<name>.json`
  (the `Checkout` step defaulted to the default branch). PR #9125 adds a `ref`
  input to `workflow_dispatch` so a UI dispatch can target `alpha-working`; until
  that lands, use the CLI form `gh workflow run "Forge Sites" --ref alpha-working`
  (it runs the workflow file AND checks out that ref).
- **Dispatch production promotions ONE AT A TIME — a second queued dispatch
  cancels the first.** The workflow has a `forge-sites` concurrency group with
  `cancel-in-progress: false`, but GitHub still keeps **only one pending run per
  group**: firing `gh workflow run … -f site=A` then `-f site=B` while A is
  queued cancels A (the newest wins). A cancelled promotion shows
  `conclusion=cancelled`, no jobs created, ~5–7 s after dispatch. Serialise:
  dispatch the canary, wait for it to finish and confirm the live
  build id, then dispatch the next site. Re-dispatch any site whose run was
  `cancelled` (the mirror branch was not touched).
- **Local preview of a built site** (a `dist/` exists): the Zed terminal
  reaps backgrounded children, so detach the server —
  `powershell.exe -NoProfile -Command "Start-Process -FilePath 'node' -ArgumentList 'node_modules/astro/bin/astro.mjs','preview','--port','4199' -WorkingDirectory '<abs target>' -WindowStyle Hidden"`.
  astro's bin is `bin/astro.mjs` (NOT `astro.js`); `astro preview` binds
  `localhost` (::1) only — probe `curl http://localhost:<port>/`, not
  `127.0.0.1`; stop via the PID from `netstat -ano | grep <port> | grep LISTEN`.
- **Velocity app — build-centric, no static preset (2026-11-06):** Velocity
  ALWAYS runs `npm install` + a build command; there is no pure static
  framework option. With `Astro-ssr` selected, a mirror branch (prebuilt
  flat files, no package.json) fails `ENOENT package.json` (rc=254). The
  working pattern: the mirror-push emission ships a **no-op package.json
  stub** (`nvoos-forge-site`, build = `node -e "…"` — quoted: `sh -c` rejects a bare `(`) beside the
  built files, and the Velocity Deployment Settings set the **Output
  Directory to the repo root (`.`)** with the default build command
  (`npm run build` — the no-op). The Cloudways MCP exposes no
  deployment-settings tool (the apps toolset's web-rules tools are
  header/redirect rules only) — these are Velocity-console UI settings.
  The mirror content itself is not the problem: verify with
  `gh api repos/nvdigitalsolutions/nvoos-forge-sites/contents/?ref=site/<name>`
  — `index.html` at root means the push is good. A hand-added stub does NOT
  survive the next mirror force-push (the push replaces branch content) —
  the stub must come from the emission, so merge the emission fix BEFORE
  the next forge-sites run.
