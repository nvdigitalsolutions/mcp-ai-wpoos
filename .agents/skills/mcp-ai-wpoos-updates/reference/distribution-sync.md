# Distribution sync runbook — npm (alpha) + Composer (Packagist)

The pass-time audit is the "Distribution sync is a three-way check" rule in
`SKILL.md` (Track A). This file is the **remediation** runbook: how to bring a
drifted published surface back in line with `alpha-working`, and why the
obvious fixes fail. Recorded from the 2027-01-02 sync (PR #9239, alpha.6).

## 1. "In sync" is content, not just version

A matching version number does **not** mean the registry serves the repo
tree. The 2027-01-02 audit found 21 published tarballs stale while every
`package.json` version matched `npm view` — commit `f5d30d7f69` (2026-12-02)
had changed package metadata/sources after the last alpha.3–alpha.5 publishes:

| Surface | Drift to look for |
| --- | --- |
| `package.json` | `"type": "module"` present; `scripts.build` = `node adapt-for-npm.cjs` (not `.js`); `peerDependencies` (e.g. `nvoos-markdown`: `marked ^9`, `dompurify ^3`) |
| Shipped sources | `SPDX-License-Identifier` header in `src/`/`bin/` files (`nvoos-llm-worker`, `nvoos-storage`, `nvoos-mcp-bridge`) |
| Package root | `LICENSE` matches root `LICENSE` preface (`nvoos-mcp-bridge`; `npm run sync -- --check` fails otherwise) |
| `repository.url` | must declare `repository.url` = `git+https://github.com/nvdigitalsolutions/mcp-ai-wpoos.git` (the `--provenance` publish fails with **E422** when it is empty — 2027-01-02: `nvoos-vad`, `nvoos-chat-bubble`, `nvoos-chat-memory-ui` had none; manual `libnpmpublish` publishes skip this check) |
| MCP manifest | `server.json` `version` **and** `packages[0].version` equal the package version (`nvoos-mcp-bridge`; `bin/check-npm-parity.php` in the Licence Boundary workflow fails the PR otherwise) |

Cheap content check: `npm pack @nvdigitalsolutions/<pkg>@<version>` into a temp
dir, extract, and compare `package.json` keys (`type`, `peerDependencies`,
`scripts.build`) and `grep -L SPDX` over the shipped files against
`packages/<pkg>/`. `dist/*.js` using `export` without `"type": "module"` is the
functional breakage — Node parses it as CJS.

## 2. npm — the regular pass

1. **Audit**: compare every `packages/*/package.json` version with the
   registry AND run the content check above for the drifted set.
2. **Version-only drift** → dispatch `npm-publish.yml` (it runs
   `npm pkg set version`, `npm run build --if-present`, `npm publish --tag
   alpha --access public --provenance`):

   ```bash
   gh workflow run npm-publish.yml --ref alpha-working \
     -f version=0.1.0-alpha.N -f packages="nvoos-model-loader nvoos-types"
   ```

   - `packages` = bare dir names, space-separated (no `@nvdigitalsolutions/`
     scope, no `packages/` prefix).
   - **Always pass `version` explicitly** — blank reads the first package's
     `package.json` version, so an older package would publish under the wrong
     version.
   - **Always pass `--ref <branch>`** when the bump is not yet on the branch
     you meant (or dispatch from the bump PR branch before it merges).
   - The workflow only validates `X.Y.Z-alpha.N`; it does not publish
     `latest`. Run with `-f dry_run=true` first when unsure (run 53290116444
     validated the full alpha.6 set before any publish).
3. **Content drift** → bump the affected `packages/*/package.json` to the new
   alpha on a branch (PR, base `alpha-working`), then dispatch from that
   branch with `--ref <branch>` (the 2027-01-02 PR #9239 pattern: 21 bump +
   `packages/nvoos-mcp-bridge/LICENSE`). Do not hand-edit versions on
   `alpha-working` directly. **Bump every version-bearing manifest in the same
   commit**: `packages/nvoos-mcp-bridge/server.json` (`version` +
   `packages[0].version`) is checked against `package.json` by
   `bin/check-npm-parity.php` — missing it fails the Licence Boundary PR check
   (`Check npm metadata parity`). Run `php bin/check-npm-parity.php` locally
   and `node sync-from-bin.js --check` in `nvoos-mcp-bridge` before pushing.
4. **Special packages** (excluded from `npm-publish.yml`'s `PACKAGES`):
   - `nvoos-mcp-bridge` → `npm-publish-nvoos-mcp-bridge.yml` (`version` +
     `tag` inputs, `tag` defaults `alpha`). Gates: `npm run sync -- --check`
     (copies `bin/` byte-identical and checks the `LICENSE` copy), `npm test`,
     `npm pack --dry-run`. Its `alpha` dist-tag can lag `latest` by several
     versions — check both.
   - `nvoos-acp` → `npm-publish-nvoos-acp.yml` (typecheck + test gates).
   - `@nvdigitalsolutions/nvoos-astro-forge` → `publish-astro-forge.yml`, tag
     `nvoos-astro-forge-vX.Y.Z` or dispatch. **Trusted Publishing (OIDC) only**
     — no `NODE_AUTH_TOKEN` may be supplied. The package must list the
     trusted publisher on npmjs.com (package → Settings → Trusted Publisher:
     GitHub Actions, org `nvdigitalsolutions`, repo `mcp-ai-wpoos`, workflow
     `publish-astro-forge.yml`); without that entry the npm PUT returns
     **404**. On 2027-01-02 latest is `0.1.1` vs repo `0.5.2`, blocked on
     that entry (owner action).
   - `nvoos-design-import` is private / outside the alpha set — report, never
     force-publish.
5. **Move `latest`** when alpha `latest` should follow the publish
   (`npm publish --tag alpha` leaves `latest` on the old version):

   ```bash
   npm dist-tag add @nvdigitalsolutions/<pkg>@0.1.0-alpha.N latest
   # CI alternative: npm-maintenance.yml operation=dist-tag-add
   #   packages="a b" version=0.1.0-alpha.N tag=latest
   ```

   `npm-maintenance.yml` `dist-tag-add` works with the automation token.
6. **Verify**:
   - dist-tags: `https://registry.npmjs.org/-/package/@nvdigitalsolutions%2f<pkg>/dist-tags`
     — this can lag behind a fresh publish too (seen 2027-01-02 for
     `nvoos-vad`/`nvoos-types` right after CI published); the definitive
     check is the version endpoint
     `https://registry.npmjs.org/@nvdigitalsolutions%2f<pkg>/<version>` → HTTP
     200, and a packument `npm view` GET can lag minutes. A stale read is not
     a failed publish.
   - Tarball content: `npm pack @nvdigitalsolutions/<pkg>@<ver>` — confirm
     `type: module`, `peerDependencies`, SPDX, `.cjs` build script.

## 3. npm token mechanics (why publishes fail)

- **Correct credential: a classic Automation token** on the `nvdigital`
  account with publish rights for the `@nvdigitalsolutions` scope (2FA
  bypass). Without 2FA bypass every publish prompts for OTP.
- `npm whoami` succeeds even for a token that **cannot publish**; a
  permission failure on `PUT` comes back as **E404** (npm masks 403), not a
  403. Do not read E404 as "package missing" when the token changed.
- **E422 provenance failure**: `npm publish --provenance` validates
  `package.json`'s `repository.url` against the provenance repo. An empty or
  missing `repository` fails the whole run (`Failed to validate repository
  information: package.json: "repository.url" is ""`) — the loop aborts and
  later packages in `packages` are not attempted, so re-dispatch with only the
  remaining names after fixing the manifest. Add the standard block
  (`type: git`, `url: git+https://github.com/nvdigitalsolutions/mcp-ai-wpoos.git`,
  `directory: packages/<pkg>`) plus `homepage`/`bugs` like the other packages.
- Rotate **both** places: local `~/.npmrc` (`//registry.npmjs.org/:_authToken=...`)
  and the GitHub secret — `gh secret set NPM_TOKEN -R nvdigitalsolutions/mcp-ai-wpoos`.
  Confirm `gh secret list` shows a fresh `updatedAt` before dispatching CI.
- **Web-OTP fallback** (only when a manual publish is unavoidable): `npm
  publish` in a non-TTY prints `EOTP … "Upgrade your client to npm@latest"`
  and npm's web-approval flow needs TTY stdin AND stdout (Zed's terminal has
  stdout only; `winpty` does not help). Workaround that worked: drive npm's
  own `libnpmpublish` (`createRequire('C:/Program Files/nodejs/node_modules/npm/package.json')`),
  pass `'//registry.npmjs.org/:_authToken': TOKEN` (scoped config key — a
  bare `token` option goes anonymous → 404), `authType: 'web'`,
  `npmCommand: 'publish'`, `npmVersion`, `nodeVersion`, `userAgent`; npm
  masks `authUrl`/`doneUrl` in its own output as `***`, so read them from
  `err.body.authUrl` / `err.body.doneUrl`, open `authUrl`, poll `doneUrl`
  (202 + `retry-after`; 200 → `{token: otp}`), then publish with `otp`. The
  OTP is single-use and `doneUrl` 404s afterwards. Manual publishes bypass
  provenance and the workflow gates — prefer CI once the secret is right.
- **Staging a branch tree from git**: `.gitattributes` has `package.json
  export-ignore`, so `git archive` **strips `package.json`** under `packages/`.
  Extract with `git ls-tree -r -z <ref> <paths>` + `git cat-file --batch`
  (the alpha.6 helper was the untracked repo-root `.tmp-publish.mjs`, deleted
  after use; never commit it).
- The local `~/.npmrc` token and the CI `NPM_TOKEN` secret are independent —
  a manual publish can succeed while CI fails, and vice versa. When CI puts
  return 404, check the secret's `updatedAt` and token type first.

## 4. Composer / Packagist — tag release

1. **Mirror sync first**: `sync-nvoos-<pkg>.yml` puts the package folder into
   the standalone mirror repo's `main`. The tag workflow refuses to tag unless
   the mirror `main` tree equals the source tree:

   ```bash
   gh api repos/nvdigitalsolutions/nvoos-<pkg>/branches/main \
     --jq '.commit.commit.tree.sha'
   git rev-parse origin/alpha-working:lib/<pkg>
   ```

   (`nvoos-content-graph-ai` differs by design — its sync workflow strips
   `repositories` from composer.json; not drift.)
2. **Dispatch the tag**:

   ```bash
   gh workflow run tag-nvoos-release.yml --ref alpha-working \
     -f version=v1.0.1 -f packages="wordpress-adapter,craft-adapter"
   ```

   `packages` accepts `core`, `wordpress-adapter`, `laravel-adapter`,
   `craft-adapter`; default `core,wordpress-adapter,craft-adapter`. It checks
   mirror tree == source and refuses an existing tag. `laravel-adapter` is
   excluded from the default set (needs the proprietary
   `nvoos/database-kernel`).
3. **Packagist** picks the tag up via the mirror's GitHub webhook — no
   further step. Registered: `nvoos/core`, `nvoos/wordpress-adapter`.
   `nvoos/craft-adapter` is **not registered yet** (owner one-time:
   packagist.org/packages/submit). Proprietary packages (`nvoos/wifi`,
   `nvoos/database-kernel`) are tag-only, never Packagist; `lib/forms-core`
   has no mirror/workflow and is unpublished.
4. **Verify a tag** (annotated or lightweight):
   `gh api repos/nvdigitalsolutions/nvoos-<pkg>/commits/v1.0.1 --jq .sha`
   resolves either; `git/ref/tags/<tag>` returns the tag object for annotated
   tags, so read the commit via the commits endpoint.

## 5. Known mirror-sync gaps (as of 2027-01-02)

- `nvoos-chatgpt-plugin`: stale since 2026-10-03 — every sync run logs
  `CHATGPT_PLUGIN_REPO_TOKEN not set` (issue #9221).
- `nvoos-helpdesk-velocity`, `nvoos-service-exchange`: mirror repos do not
  exist (sync targets 404) — create the repo or drop the workflow.
- `nvoos-content-graph-ai`: tree difference is by design (see §4.1).
- 20/22 mirror syncs matched `origin/alpha-working:<dir>` on 2027-01-02.
