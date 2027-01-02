# Profile repo sync & living-graph rebuild (Proposal 236)

The profile living graph is the one pipeline that writes into a **second
repository** — `nvdigitalsolutions/nvdigitalsolutions` (the profile README
repo). Its generator lives here, its output is published from there.

| Piece | Location |
|---|---|
| Generator (MIT, own package) | `examples/nvoos-profile-graph/` |
| Mirror in the profile repo | `profile-graph/` (copied by `sync-profile.mjs`) |
| Profile workflow | `.github/workflows/graph.yml` in the profile repo |
| Facts source | `nvdigitalsolutions/mcp-ai-wpoos` @ `main` |
| Explorer (GitHub Pages) | `https://nvdigitalsolutions.github.io/nvdigitalsolutions/` |
| Live snapshots | `…/data/meta.json`, `…/data/graph.json` |

The profile workflow clones mcp-ai-wpoos @ `main` (`SOURCE_REF` in
`graph.yml`), gathers facts, and commits the README block, the date-versioned
SVG (`assets/graph/<date>/`) and `history.json` back to the profile repo.
Generator and explorer changes live in `profile-graph/{tool,site}` (copied by
`sync-profile.mjs`), so they go live as soon as the sync lands and the
workflow is dispatched — even before the PR reaches `main`. Fact changes (new
skills, proposals, addons, examples) only reach the live graph after they are
merged to `main`, because that is the ref the workflow clones.

`graph.yml` has **no push trigger**: automatic runs are the 06:00 UTC schedule
and the `nvoos-release` `repository_dispatch`; merging to `alpha-working`
triggers neither. Pushing a sync commit to the profile repo only updates the
files — run `gh workflow run graph.yml -R …` to rebuild and redeploy Pages.
`main` can lag `alpha-working` by thousands of commits (3,826 on 2027-01-02):
a rebuild after an `alpha-working` merge keeps the old fact counts; only an
`alpha-working → main` sync moves them. Explorer and generator source changes
still ship from the sync + dispatch.

## Local rebuild

The worktree is a **shallow** clone, so `collectBirthDates` returns nothing and
the time machine is empty locally (expected — the collector drops boundary
additions instead of guessing). For a faithful rebuild, clone a blobless
partial copy and sparse-checkout the facts paths:

```sh
git clone --filter=blob:none --no-checkout --single-branch --branch main \
  https://github.com/nvdigitalsolutions/mcp-ai-wpoos.git tmp/probe-clone
MSYS_NO_PATHCONV=1 git -C tmp/probe-clone sparse-checkout set --no-cone \
  '/.agents/skills/' '/.github/agents/' '/addons/*/README.md' \
  '/addons/*/package.json' '/addons/*/composer.json' '/addons/*/readme.txt' \
  '/addons/*/.wordpress-org/' '/addons/*/*.php' '/addons/pro/includes/tools/' \
  '/docs/' '/examples/*/README.md' '/examples/*/package.json' \
  '/examples/*/composer.json' '/examples/*/readme.txt' '/examples/*/*.php' \
  '/includes/tools/' '/includes/infrastructure/providers/' \
  '/includes/data/model-catalog.json' '/packages/' '/plugins/'
git -C tmp/probe-clone checkout
node examples/nvoos-profile-graph/tool/build-graph.mjs \
  --repo tmp/probe-clone --out examples/nvoos-profile-graph/site/public/data
npm test --prefix examples/nvoos-profile-graph
```

- **`MSYS_NO_PATHCONV=1` is required** for `git sparse-checkout set --no-cone`
  on Windows: MSYS rewrites a leading `/` (`/addons/...` becomes
  `C:/Program Files/Git/addons/...`) and every pattern silently misses.
- **Add a sparse pattern whenever a collector reads a new path** (the
  `.wordpress-org/` listing marker and `includes/data/model-catalog.json` are
  on the list for exactly that reason). A missing pattern does not error — it
  collapses counts — so the workflow's "Assert the graph is not collapsed"
  step fails the run on `toolkits`, `tools_pro`, `addons`, `examples` or
  `< 80 %` dated nodes.
- **`--shallow-since` is not an option for the CI clone.** Birth dates need the
  full history; the blobless clone of this repo measured ~11 s / 30 MB and the
  sparse checkout ~25 s.
- **`git log --name-only` on a `blob:none` clone lazily fetches blobs** for
  rename detection and can hang a run. Every history read passes `--no-renames`
  with a `--maxBuffer` and a 240 s timeout; a test asserts no pack file is
  written.
- Preview the built site: `node examples/nvoos-profile-graph/tool/serve.mjs
  --root examples/nvoos-profile-graph/site/dist --port 4173` (serves under
  `/nvdigitalsolutions/`). Start it detached — the terminal tool kills
  foreground servers when the call returns.

## Sync to the profile repo

```sh
gh repo clone nvdigitalsolutions/nvdigitalsolutions tmp/profile-repo
node examples/nvoos-profile-graph/tool/sync-profile.mjs --profile tmp/profile-repo --no-readme
```

- `--no-readme` after the first publish: the README's fenced block carries the
  live run's counts and commit sha, and `sync-profile.mjs` would overwrite
  them with the local (shallow, incomplete) snapshot. `--readme-only` rewrites
  just the block; a fresh profile repo takes the full sync (sources + workflow
  + block).
- `sync-profile.mjs` copies `tool/`, `site/` (without `node_modules`, `dist`,
  `public/`), both lockfiles, `.gitignore` and the workflow into
  `<profile>/profile-graph/` and `<profile>/.github/workflows/graph.yml`, and
  writes the MIT `LICENSE` to the profile-repo root and `profile-graph/` (the
  root `LICENSE` is what GitHub detects as MIT). Site dependency changes ride
  on the synced `site/package.json` + lockfile — the workflow's `npm ci`
  rejects a mismatched lockfile. Tests that call `copySources()` run in the
  mirrored copy (profile-repo `npm test`), where `profile/` does not exist —
  pass `{ exampleDir, toolDir }` (the LICENSE test does). The example's
  `README.md` design notes are **not** synced: they live only in the monorepo
  (`examples/nvoos-profile-graph/README.md`), so a design-note change ships as
  a monorepo PR only.
- **Commit identity in the profile repo**:
  `NV Digital Solutions <85486977+nvdigitalsolutions@users.noreply.github.com>`
  with `git -c commit.gpgsign=false commit …`.
- The daily workflow pushes bot commits
  (`chore(profile-graph): rebuild YYYY-MM-DD`). Before pushing your sync,
  `git fetch origin main` and rebase/merge the bot commit — a stale local tip
  is rejected non-fast-forward.
- **The bot rebuild rewrites history (2027-01-02).** `git fetch origin main`
  after a rebuild reports a **forced update** (`+ cb0185e…731c547 main -> main`,
  grafted), so a local sync commit on the old tip cannot be rebased. Re-apply
  it on the new tip: `git fetch origin main --depth=1`,
  `git checkout -B main origin/main`, confirm the remote tip already holds any
  earlier synced change (`git show origin/main:<path>`), re-copy the changed
  files from the worktree, commit, push. The clone is depth-1 with
  `core.autocrlf=false`; `cp` the edited source files across and check the
  clone diff before committing.
- Never `git add -A` here: on Windows the clone has `core.autocrlf=true` and
  `git status` shows every file as modified (stat-only CRLF noise). The real
  change set is `git diff --numstat | awk '$1 != 0 || $2 != 0'` plus
  `git status --porcelain | grep '^??'`.
- **Throwaway-clone shortcut (2027-01-02):** in a fresh clone only, set
  `git config core.autocrlf false` and then `git add -A` — git re-hashes and
  stages only real content (22 files for the 3D/type sync: 17 modified + root
  and `profile-graph/` LICENSE, `graph3d.ts`, 2 stubs), storing LF blobs while
  `git status` can keep showing stat-only noise. Confirm with
  `git diff --cached --stat` before committing.
- **Validate the synced clone before pushing:** `npm ci && npm run build` in
  `profile-graph/site` (tsc + vite; a 3D-capable build emits the lazy
  `dist/assets/graph3d-*.js`, ≈245 kB gzip) and `npm ci && npm test` in
  `profile-graph` (85 tests).
- **Build the sync commit with a temp index**, so LF blobs are stored instead
  of CRLF-worktree ones: `git hash-object -w --path=<relpath> <relpath>` per
  changed/new file (`--path` applies the clean filter, so the stored blob stays
  LF and matches the monorepo blob sha), then
  `GIT_INDEX_FILE=<abs>/.git/tmp-idx git read-tree origin/main`,
  `git update-index --add --cacheinfo 100644,<blob>,<path>` for each,
  `git write-tree`, check `git diff-tree -r --name-status origin/main <tree>`
  lists only your files, then `commit-tree` with the bot identity below,
  `git update-ref refs/heads/main <commit>`, `git read-tree <commit>`,
  `git push origin main`; `rm` the temp index afterwards.

## Dispatch and verify

```sh
gh workflow run graph.yml -R nvdigitalsolutions/nvdigitalsolutions --ref main
gh run list -R nvdigitalsolutions/nvdigitalsolutions --workflow graph.yml --limit 3
gh run view <run-id> -R nvdigitalsolutions/nvdigitalsolutions
```

- The workflow **only commits and deploys from the default branch** (`PUBLISH`
  gate; the deploy job re-checks the branch). A manual run on another branch
  still runs `npm test` and the build.
- Verify the **live** artefacts, not the run's log alone:

```sh
curl -s https://nvdigitalsolutions.github.io/nvdigitalsolutions/data/meta.json
curl -s https://raw.githubusercontent.com/nvdigitalsolutions/nvdigitalsolutions/main/README.md
```

`meta.json` should carry a `generated_at` inside the last day, the source sha of
the mcp-ai-wpoos `main` commit it read, and counts that match the workflow
log's `facts ok:` line. The profile README block sits between
`<!-- nvoos-graph:start -->` and `<!-- nvoos-graph:end -->`. For a generator
change, also check the deployed shell for the new control (e.g.
`curl -s https://nvdigitalsolutions.github.io/nvdigitalsolutions/ | grep -o 'wing-filter'`)
and the published `data/graph.json` for the new fields/edges. Example (3D +
default-by-type sync, 2027-01-02): `grep -o 'id="dim-3d"'` on the HTML,
`basis:"type"` next to `label:"Everything"` in the hashed JS bundle, and the
lazy `assets/graph3d-*.js` chunk returning 200. Poll the run with
`gh run view <id> -R nvdigitalsolutions/nvdigitalsolutions --json status,conclusion,jobs --jq '{status,conclusion,jobs:[.jobs[]|{name,status,conclusion}]}'`
in short sleeps rather than `gh run watch` — and if you do watch a run in
another repo, pass `-R`: without it `gh` resolves the run id in the cwd repo
and 404s.
- **README links open in the same tab (PRs #9237, #9238).** GitHub strips
`target="_blank"` from README anchors, so the generated
`**[Explore the live graph →](…)**` link — and the `ecosystem.svg` image,
wrapped in the same link — opens in the same tab; both carry a `title`
hint for middle-click / Ctrl-click. The explorer top bar has a `← Profile`
link (`#profile-link`) that calls `history.back()` when the referrer is
github.com (and history has a previous entry) and otherwise follows the
plain link to the profile repository.
- Pages must be enabled once by a human (Settings → Pages → Source: GitHub
  Actions): `GITHUB_TOKEN` cannot create the Pages site. Workflow permissions
  are repo-level read + job-level `contents: write` (rebuild) and
  `pages: write` + `id-token: write` (deploy).
- **The browser caches Pages' `index.html`.** Right after a deploy
  `browser_navigate` can still load the previous hashed bundle. Confirm with
  `[...document.querySelectorAll('script[src]')].map(s => s.src)` /
  `performance.getEntriesByType('resource')`, and navigate with a
  cache-busting query (`…/?cb=<sync-sha>#dim=3d`) to pick up the new
  `assets/index-*.js` (read the live hash first:
  `curl -s …/ | grep -oE 'assets/index-[A-Za-z0-9._-]+\.js'`).
- **3D time-machine check (Playwright).** The debug hooks are
  `window.nvoosGraph3D.graph.graphData().nodes.length` (3D) and
  `window.nvoosGraph.cy.nodes().length - cy.nodes('.cg-hidden').length` (2D
  visible). Set `#time` to `0` + `dispatchEvent(new Event('input'))`, click
  `#time-play`, then sample both every 500 ms: they must agree while playing.
  Before the throttle fix (#9241) 3D stayed at 10 nodes while 2D grew to 20,
  catching up only after pausing.
- **Testing a local build in the browser without a server.** Background servers
  started in the terminal die when the call returns (`nohup … &` included), and
  `browser_run_code_unsafe` cannot `import('node:http')`
  (`ERR_VM_DYNAMIC_IMPORT_CALLBACK_MISSING`). Use
  `page.route('**/*', route => route.fulfill({ path: '<site/dist>/' + pathname.slice('/nvdigitalsolutions/'.length) ))`
  and open `http://127.0.0.1:4174/nvdigitalsolutions/#dim=3d` — the route answers
  every request from `dist/` without any network listener.

## Facts the collectors read (keep in sync with the docs)

- **Providers = 19** — the client classes under
  `includes/infrastructure/providers/` plus `models[].provider` in
  `includes/data/model-catalog.json`; this mirrors
  `WP_MCP_AI_Model_Config::get_all_provider_slugs()` (catalog 18 + runtime
  `unsloth`). Azure, Embedded, WebLLM and TypeSafe Jev are catalog-only (no
  class file; the node's `path` is the catalog). Normalise class slugs to the
  catalog form (`lm-studio` → `lm_studio` → `provider:lm-studio`) so the two
  sources never produce two nodes. `nv_hosted` (Pro's filter-registered NV
  oOS Cloud adapter in `addons/pro/includes/providers/`) is deliberately **not**
  in the 19.
- **WP.org listings = 5** — a `plugins/<slug>/readme.txt`, or an
  `addons/<folder>/readme.txt` beside a `.wordpress-org/` assets mirror. The
  addon listing's slug is the main plugin file's `Text Domain`
  (`addons/docs-hub` → `nvoos-docs-hub`). `addons/embedded` and
  `addons/page-agent` have a readme but no listing; folder names never imply
  one. See the `mcp-ai-wpoos-wporg-submission` skill for the live slug table.
- **Proposal relations only from declarations** — `related_to` reads
  `**Related:**` / `See also` lines (max five targets, directed low → high
  number); markdown body links are ignored because they turned every proposal
  into one ring. Proposals are `contains`ed by `doc-area:project` and
  `related_to` gets a long weak spring in `layout.mjs`.
- **Cross-links are evidence-only** (`tool/lib/cross-links.mjs`) — a proposal
  or skill document naming another node's repo path (bounded match: not
  mid-path, not a longer slug) links the artifact: `example/addon/package/
  listing/agent implements proposal`, `skill documents proposal`,
  `skill documents <node>`, `skill related_to skill`. A skill, agent, example,
  addon or package whose own top-level files cite `Proposal NNN` gets
  `documents` (skill) or `implements` (rest). `addons/pro` (container of every
  Pro toolkit) and listings sharing their addon folder path are never
  path-mention targets; no fuzzy name matching.
- **Wing / room (MemPalace naming)** (`tool/lib/wings.mjs`) — every node gets
  `wing` (the curated product that `contains`/`published_as`/`uses` it, or its
  `belongs_to` repo/addon, or a proposal's doc area; `studio` for the studio,
  its products and unclaimed repos) and `room` (plural type: `proposals`,
  `skills`, `docs`, …) — the same vocabulary as the agent-memory `wing`/`room`
  scope and Graphify's `wing:*`/`room:*` nodes. The explorer colours by Wing
  (`by=wing`), filters with **Wing & room** selects (`w=` / `r=` in the hash)
  and shows both in the detail drawer.
- **Skills belong to their product** — `products.mjs` carries a curated
  `skills` list per product and `applyProductEdges` adds `product contains
  skill` for each (99 edges on 2027-01-02: nv-oos 37, pro-toolkit 33,
  astro-forge 11, media-studio 5, design-system 4, content-graph 2,
  astro-velocity 2, pro-spa 2, mcp-gateway 1, cognition 1, schedule-anything 1).
  The skill keeps its `belongs_to repo:mcp-ai-wpoos` edge but sits in the
  product's wing and depth floor, and the **Skills & agents** view includes
  product nodes so the links show there too. Skills for external systems
  (Hermes host, Frappe bench, ArtCraft MCP) stay on the repo only. Applied
  after the product birth pass, so a skill's date never moves a product's
  `created_at` (PR #9240).
- **Time machine** — `collectBirthDates` reads full-history first adds
  (`--diff-filter=A --no-renames`); the explorer's date slider skips `repo`
  nodes (the 2021 repo creation date skewed the range) and floors the window
  at max − 550 days.
- **3D sync around the time machine** — `refresh()` runs on every animation
  frame while the time machine plays and on every slider `input`, so the
  explorer's 3D snapshot sync (`scheduleScene3D` in `site/src/main.ts`) is a
  leading + trailing throttle (`util.ts` `throttle()`, 120 ms): a trailing
  debounce is reset forever by the per-frame caller and freezes the 3D scene
  (PR #9241). The content graph plugin's `sync3D()` uses the same throttle
  (1.3.1, PR #9242).
