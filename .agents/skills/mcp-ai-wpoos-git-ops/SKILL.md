---
type: Skill
name: mcp-ai-wpoos-git-ops
description: "Git/GitHub workflow for mcp-ai-wpoos: PRs against alpha-working, staged commits (no git add -A), stacked-PR rebase, alpha-working → main squash-sync, shared-worktree discipline (no reset --hard over other agents' edits, --autostash), worktree cleanup, gh CLI gotchas. Use when creating or fixing PRs, syncing alpha-working to main, or pruning merged worktrees."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# mcp-ai-wpoos — Git & PR ops

## Branch & PR discipline

- **PR base is `alpha-working`.** The owner merges manually — agents never
  merge their own PRs. Clusters land as one PR per cluster (see the
  `mcp-ai-wpoos-test-suite` skill for the cluster workflow).
- Branch naming: `feat/<track>-<descriptor>`; stack dependent work on top of
  the unmerged parent branch, open the child PR with **base = the parent
  branch** (so the diff is only the delta), and name the parent PR number in
  the body. If the parent merges and its branch is deleted, retarget the child
  to `alpha-working` and rebase the delta.
- **Prove the base is alive BEFORE merging a stacked child.** Read the child's
  base, then the parent PR's state:

  ```sh
  gh pr view <child> --json baseRefName      # base = fix/<parent>
  gh pr view <parent> --json state,mergedAt  # MERGED already? stop
  ```

  A base whose parent PR is already `MERGED` is a dead branch: retarget the
  child to `alpha-working` and rebase the delta instead of merging. A squash
  merge into a dead base looks green, reports `MERGED`, and the commit is gone
  (2026-11-12 #7604; recurred 2026-11-16 #7848 — recovered by replaying its
  commit in #7851, because production ran the code while `alpha-working` did
  not, so the next scaffold would have regressed it). `delete_branch_on_merge`
  is ON repo-side since 2026-11-16, so GitHub now retargets a child
  automatically when the parent's branch is deleted — a base branch that still
  exists after its parent merged is the warning sign.
- **Stage explicitly.** Never `git add -A` — the worktree often holds build
  artifacts and local state (e.g. `.lighthouseci/`, `test-results/`). Use
  explicit paths, or pathspec exclusions:
  `git add examples/nvoos-astro-velocity ":(exclude)…/test-results"`.
- **Image assets need `git add -f`.** This clone's `.git/info/exclude` ignores
  `*.png` and `*.svg`, so new screenshots/banners never appear in `git status`
  and a plain `git add` skips them. Force-add them and confirm they are in
  `git diff --cached --name-only` — otherwise a README commit ships image
  links to files that were never staged.
- **Never share a file with another open PR.** If an open PR already modifies
  a file, keep that file out of yours and land your edit after the other PR
  merges. Two open PRs touching the same hunks guarantee a conflict; this is
  overlapping file ownership, not a stacked branch. (2026-12-05: a docs PR
  left the 189 plan and the Frappe runbook to the open P2 PR for this reason.)
- **A red check may be inherited, not yours.** Before debugging a failing job
  on your PR, check whether the base branch fails it on its own head:

  ```sh
  gh run list --branch alpha-working --workflow "<workflow name>" \
    --limit 3 --json databaseId,conclusion,headSha
  gh run view <id> --log-failed | grep -E "✘|Failed asserting"
  ```

  A job that fails identically on `alpha-working` is pre-existing: say so and
  leave it to its own PR rather than widening an unrelated change (2026-11-22:
  an unported CG dj-management envelope drifted `PHPUnit Pro Addon / test
  (monolith)` red on every PR; the fix landed separately as #8112).
- **Creating a branch from `origin/alpha-working` with a dirty tree.** The edits
  carry over on `git switch -c <branch> origin/alpha-working` — but only when
  the touched files are identical on both sides. Prove it first:

  ```sh
  git diff --stat origin/alpha-working HEAD -- <the dirty files>
  ```

  Empty output means the switch is safe. Note the new branch tracks
  `origin/alpha-working`, so push with an explicit refspec:
  `git push -u origin HEAD:refs/heads/<branch>` — a bare `git push` can never
  land on the base branch that way.
- Commits: imperative subject ≤ 50 chars, body only when useful (wrap at 72).
- **`git push HEAD:refs/heads/<branch>` pushes whatever the worktree has checked
  out.** After a concurrent switch that is the other agent's branch: the ref name
  looks right but the commit is wrong, and the pushed range can carry *their*
  commit into your PR (2026-11-30: a doc commit landed on
  `feat/eca-scope-and-strict-a11y`; my branch had to be rebuilt with
  `commit-tree` and the PR force-pushed). Push the explicit local ref --
  `git push origin feat/x:refs/heads/feat/x` -- and re-read
  `git branch --show-current` immediately before staging, not earlier.
- **Build a commit with zero worktree contact** when the file must never appear in
  another agent's `git status`: write it to `/tmp`, then
  `git hash-object -w /tmp/f` for the blob,
  `GIT_INDEX_FILE=$(git rev-parse --absolute-git-dir)/tmp-idx git read-tree <base>`,
  then `update-index --cacheinfo 100644,<blob>,<path>`, `write-tree`,
  `git commit-tree <tree> -p <base> -F msg`, and
  `git update-ref refs/heads/<branch> <new> <base>` (refuses if the branch moved).
  Used for both commit-identity PRs; no checkout, no stash, no index race.
  New files stay **untracked** in the shared worktree after the push, so a
  concurrent `git pull`/clean can remove them (2027-01-02: two new lib files and
  their tests vanished mid-session and had to be re-written). Keep the blobs or
  a copy in `/tmp`, or recover them from the pushed branch, before touching the
  tree again. Run commits with `GIT_EDITOR=true git commit …`; read-only git
  with `--no-pager`; prefer `git --no-optional-locks status`.

- **Cut every branch from `origin/<base>`, never from the local base**
  (2026-12-02). In a shared worktree the local `alpha-working` can carry
  other agents' unpushed commits. `git switch -c feat/x` inherits them, and
  the PR then shows dozens of files that are not yours — two PRs did exactly
  that in one session (77 and 80 files instead of 2 and 1). Always
  `git switch -c feat/x origin/alpha-working`, and check
  `git diff --stat origin/alpha-working...HEAD` before pushing.

## Merging when the merge API 500s (2026-12-10)

`gh pr merge` / `PUT /pulls/<n>/merge` answering **HTTP 500 with an empty
body** while `GET /pulls/<n>` says `mergeable: true` is the merge service
failing, not your PR: unprotected branches merge with `mergeable_state:
unstable`, and squash/merge/GraphQL fail together. Merge locally at
`origin/<base>` with `--no-ff` and push — the PR flips to `merged` because its
head commits become reachable from the base. That leaves a merge commit where
the repo normally squashes, so say so. The full recipe — diagnostics, the
`--no-ff` sequence and the PR-body restore — is in
[`reference/merge-api-and-rebase-traps.md`](reference/merge-api-and-rebase-traps.md).

## Partial-refspec fetches leave the tracking ref stale (2026-12-02)

`git fetch origin alpha-working` writes `FETCH_HEAD` but does **not** update
`refs/remotes/origin/alpha-working` here. Reads against `origin/alpha-working`
then describe a tree that no longer exists — in one session that produced
"the merge didn't land" twice while the remote was already ahead. Use the
explicit refspec:

```sh
git fetch origin +refs/heads/alpha-working:refs/remotes/origin/alpha-working
```

Never run that fetch and a read of the same ref **in parallel** (two
`terminal` calls in one block): the read can win the race and report the
pre-fetch tree. Fetch first, then read in a separate call.

## A push that enumerates the whole tree means the remote base moved (2026-12-31)

A one-commit push from a **shallow** clone hangs in `Compressing objects`
(`Enumerating objects: 8306`, `Counting objects: 3928`) — instead of the
`git rev-list --objects origin/alpha-working..HEAD` delta of 8 objects —
when the remote branch tip moved forward since your last fetch. The client
does not have the new tip or its ancestry, cannot prove the base is shared,
and tries to send the whole tree.

Confirm and fix — `ls-remote` shows the remote tip without a fetch:

```sh
git ls-remote origin refs/heads/alpha-working        # remote moved ahead?
git fetch origin +refs/heads/alpha-working:refs/remotes/origin/alpha-working
git push origin feat/x:refs/heads/feat/x
```

The fetch can itself take minutes when the new commits carry binary build
artefacts (raise `timeout_ms`); after it the same push sends only the delta.

## Stacked PRs after a squash merge (the recipe that works)

When the parent PR was **squash-merged**, a stacked branch shows add/add
conflicts on every file both sides "added" — even when the squashed tree is
byte-identical to your baseline. Fix by rebasing **only your delta** onto the
updated base:

```bash
git fetch origin alpha-working
# Optional diagnosis — exits 1 when conflicts exist:
git merge-tree --write-tree origin/alpha-working HEAD
# Verify the squash tree equals your old baseline (empty diff = clean replay ahead):
git diff <squash-merge-sha> <old-baseline-sha>
# Replay only the commits after the baseline.
# --autostash is required in a shared worktree (another agent's unstaged
# edits would otherwise make the rebase refuse to start).
git rebase --autostash --onto origin/alpha-working <old-baseline-sha> <branch>
git push --force-with-lease origin <branch>
```

- Expect **zero conflicts** during the replay when the squash tree matches
  your baseline; conflicts mean something else changed — abort and
  investigate before continuing.
- After the rebase the PR shows only your delta; re-verify
  `gh pr view <n> --json mergeable,mergeStateStatus` (`MERGEABLE`).
- **Never merge the child into a parent branch that has already merged
  (2026-11-12).** #7604 (base `feat/release-mirror-artifacts`) was merged
  15 s AFTER #7603 squash-merged into `alpha-working`; the child's commit
  landed on the now-dead parent branch and never reached `alpha-working`.
  Immediately before merging a stacked child, check
  `gh pr view <parent> --json state,mergedAt`; if the parent is already
  `MERGED`, do not merge the child into its base — replay the delta onto
  `alpha-working` as a fresh PR (recovery: #7606).
- GitHub Docs reference: "Managing stacked pull requests" /
  "Troubleshooting stacked pull requests" (`gh stack rebase` alternative).

## Sequencing a fix-PR against a sweep-PR (2026-11-23)

When a sweep branch cannot go green on its own — because the failing tests are
fixed by a *separate* PR — ordering is the whole fix:

- **Merge the fix PR first.** The sweep branch predates it, so its full-suite
  run keeps reporting the same failures however clean its delta is
  (#8118 → #8117). Merging the sweep first puts those failures on
  `alpha-working` until the fix lands.
- **Sync after, don't fold.** Merging the base into the sweep and re-running CI
  costs one cycle — the same as folding the green PR into the sweep, which
  costs one cycle *and* destroys a review unit (the folded PR then has to be
  closed unmerged).
- **Verify the merge by content, not by the squash subject.**
  `git show origin/alpha-working:path | grep -n '<marker>'`, or
  `git grep -n '<marker>' origin/alpha-working -- path`. Subjects can match
  while the tree differs.
- **`gh pr checks` exits 8 when checks are merely pending**, not failed. A
  job-level `status` can also lag its step list by minutes — confirm with
  `gh api repos/<org>/<repo>/actions/jobs/<id> -q '.status'`.
- **`git push -u` can fail writing `.git/config` in a shared worktree**
  (`Permission denied`) *after* the refs have landed. Check the remote ref; do
  not treat it as a failed push.

## The PR was merged WHILE you were pushing (2026-11-09)

A squash-merge can land between two of your commits. The `git push` still
succeeds — the branch accepts it — but the PR is already frozen at its merged
head, so the new commits sit on a dead branch and never reach the base.

Detect (they diverge):

```bash
gh pr view <n> --json state          # MERGED
gh api repos/<o>/<r>/branches/<branch> --jq .commit.sha | cut -c1-10
gh api repos/<o>/<r>/pulls/<n> --jq .head.sha        | cut -c1-10
```

Fix — replay the post-merge commits onto the new base and open a FRESH PR:

```bash
git checkout -b <new-branch>
git rebase --onto origin/alpha-working <the merged head sha>
# the replay is clean when the squash tree matches the old head's tree
git push -u origin <new-branch> && gh pr create --base alpha-working
```

Prevention: before adding a commit to a PR that has been green for a while,
run `gh pr view <n> --json state`. Owner-merge on this repo means a green PR
can disappear under you between tool calls.

## Freeze a PR branch once it is mergeable (the lost-commit trap, 2026-11-06)

Follow-up commits pushed to an OPEN PR branch silently vanish when the
owner squash-merges the PR **before those pushes** — the squash only
takes the branch state at merge time (observed: the forge-sites workflow
fix + the skills-doc commit were both lost this way and had to be
recovered as new PRs).

- Once a PR is mergeable, STOP pushing to its branch. Any new work goes
  on a fresh branch (stack it on the PR branch, then rebase after the
  merge).
- After a merge, **forensic the squash** before assuming it took
everything:
  `git diff <squash-sha> <branch-tip-sha>` — anything listed as
  additions-from-the-tip that the squash lacks was MISSED; recover it
  as a new PR. (The reverse direction shows rebase-at-merge artifacts —
  newer base content your tip predates — those are fine.)

### Auto-merge has no review window (2026-11-26)

Auto-merge fires as soon as GitHub considers the PR mergeable — **before the
checks finish**. Measured: #8302 merged 29 s after `gh pr create` while
`Licence Boundary` was still running; that job failed 25 s later, leaving
`alpha-working` red. The follow-up #8304 merged **26 s** after opening.

- Open the PR only when the branch is final. Run the gates locally first;
  there is no window to add a fix afterwards.
- `gh pr reopen` refuses a merged PR (`can't be reopened because it was
  already merged`). Recovery is a fresh branch off the updated base plus a new
  PR — never a push to the merged branch.
- `state: closed` does not distinguish merged from abandoned:
  `gh api repos/<o>/<r>/pulls/<n> --jq '{state,merged,merged_at}'`.

## GitHub Actions expressions: `||` is `if:`-only (2026-11-06)

The `||` / `&&` operators exist ONLY inside `if:` conditionals. In
`env:` blocks, `${{ vars.X || 'default' }}` evaluates EMPTY — a workflow
that passes the result into a CLI flag silently sends `""` (the
forge-sites `--mirror-repo` failure). Default env values belong in the
shell: `VAR="${VAR:-default}"` in the `run:` block, with the raw variable
left in `env:` as the override point.

## Reusable workflows: secrets must be mapped by name (2026-11-12)

GitHub Actions cannot resolve a secret through a dynamic name
(`secrets[format(...)]` is not supported — it evaluates empty). Declare one
generic secret on the `workflow_call` boundary and map each caller's real
secret into it:

```yaml
uses: ./.github/workflows/mirror-release.yml
secrets:
  MIRROR_TOKEN: ${{ secrets.NVOOS_CONTENT_GRAPH_REPO_TOKEN }}
```

Keep the declared secret `required: false` when callers should stay green
before the token exists, and probe it in a preflight job
(`[ -n "$TOKEN" ]`) — `if:` cannot read `secrets`.

## alpha-working → main squash-sync (the release-sync recipe)

`main` mirrors `alpha-working` through periodic "Merge alpha-working into
main (squashed)" PRs (#7310, #7317, #7369 — head `merge/alpha-to-main-sync-*`,
base `main`). The acceptance test is **tree identity**: after the merge,
`git diff --stat origin/main origin/alpha-working` must be empty. Build
artifacts always resolve to **alpha-working's copies** (the #7117 "keep
alpha-working ZIP copies" convention — main's own workflows regenerate them
post-merge anyway).

```bash
git fetch origin alpha-working main
git checkout -b merge/alpha-to-main-sync-<ver> origin/main
git merge --squash origin/alpha-working
```

1. **Expect a large conflict set.** Main's squashed history makes many files
   "both added"/"both modified" (skills, `.context/*`, docs) and main's build
   workflows add their own artifacts (SPA addon ZIP rebuilds, console `dist/`
   chunk-hash rotations, stale previous-version ZIPs). Main-line *twin* PRs
   (dictate fixes #7352/#7355/#7357) are tree-identical to their alpha twins
   and merge cleanly — never hand-merge them.
2. **Resolve everything to alpha's tree:** `git checkout origin/alpha-working -- .`
   stages alpha's version of every path and clears all conflicts.
3. **Sweep the leftovers — step 2 is not enough.** Two silent keepers survive:
   - modify/delete auto-resolutions: main modified a file alpha deleted, and
     `git merge --squash` keeps main's copy **without conflict**;
   - index-only files: paths in main's tree that alpha never had (old-hash
     `dist/` chunks, stale build ZIPs) stay staged by the checkout.
   Enumerate with `git diff --cached --name-only origin/alpha-working`; for
   each path, if it exists in alpha (`git cat-file -e origin/alpha-working:<path>`)
   re-checkout it, otherwise `git rm --ignore-unmatch` it. The 1.2.15 sync
   left 97 such files (78 old-hash console chunks + 19 stale 1.2.13 ZIPs).
4. **Verify before committing:** `git diff --stat origin/alpha-working` empty
   and `git diff --name-only --diff-filter=U` empty (tree identity).
5. Commit: `Merge alpha-working into main (squashed)` — **no skip-ci
   markers** (a marker in the squashed message suppresses every main
   workflow, and this push is what triggers the rebuilds).
6. Push, open the PR against **`main`** (the `chore/merge-alpha-working-into-main`
   branch is v1.1.49-era and stale — use a fresh name), squash-merge to one
   commit, then re-verify tree identity against the new `origin/main`.

Ownership: sync PRs are owner-merged (agents create + prepare them; ask
before merging one yourself). A docs catch-up pass usually triggers the
sync.

## Shared worktree discipline (2026-10-30)

Moved to [`reference/shared-worktree-discipline.md`](reference/shared-worktree-discipline.md) — never `reset --hard` over other agents' edits, collision-set restore, `--autostash` rebases.

## Isolated worktrees, allowlist staging, reaping (2026-11-16, Wave 0 admin PR)

When another agent's uncommitted edits block an in-place `git checkout -b`,
build the PR in a throwaway worktree rather than negotiating the shared index:

```sh
git fetch origin alpha-working --quiet
git worktree add .wt-<task> --detach origin/alpha-working
git -C .wt-<task> checkout -b feat/<track>-<descriptor>
```

Copy only your own paths in, then stage from an **explicit allowlist** — never
`git status --porcelain`, which cannot tell your files from theirs (it missed a
foreign *move* once, so the old and the new name both looked unremarkable):

```sh
while IFS= read -r f; do git -C .wt-x add -- "$f"; done < /tmp/mine.txt
git -C .wt-x add -- <late additions>
git -C .wt-x diff --cached --name-only | sort > /tmp/staged.txt
(cat /tmp/mine.txt; echo <late additions>) | sort > /tmp/expected.txt
comm -23 /tmp/staged.txt /tmp/expected.txt   # foreign risk — must be empty
comm -13 /tmp/staged.txt /tmp/expected.txt   # missing      — must be empty
```

- **A modified tracked file you copy in may have moved on upstream
  (2026-12-16).** The shared tree's HEAD is often behind
  `origin/alpha-working`; before copying a modified path run
  `git --no-pager diff --stat <shared-HEAD> origin/alpha-working -- <paths>`.
  If upstream touched it, start from `git show origin/alpha-working:<path>`
  and re-apply your edit — copying the shared copy silently reverts upstream
  (seen on `docs/project/proposals/README.md`, which had gained a merged
  proposal entry while the working copy added another). Untracked new files
  cannot drift.

- **Sparse `--no-checkout` worktree for lockfile/config-only work
  (2026-12-10).** When the task only needs a handful of files (lockfile
  regen, override checks, skill edits), skip the full checkout that can take
  minutes on this repo:

  ```sh
  git worktree add --no-checkout .wt-<task> <branch>
  git -C .wt-<task> checkout HEAD -- package.json package-lock.json .npmrc
  ```

  **`--no-checkout` leaves the index empty, so `git status` reports the
  whole tree as staged deletions (`D ` in column 1). Committing from that
  index would delete every file.** Run `git -C .wt-<task> reset --mixed HEAD`
  (index only; worktree untouched) before staging anything — a pathspec
  `git checkout HEAD -- <paths>` does not clear the other deletion entries.
  Copy `.npmrc` into the sparse tree before running npm: without
  `legacy-peer-deps=true` npm 10 fails with a spurious ERESOLVE before it
  reaches the lockfile sync check. `npm install --package-lock-only` and
  `npm ci --dry-run` do not need `node_modules`. Editor `edit_file` may
  answer "path not found" inside the worktree while `write_file` can create
  new scratch files; edit existing text with `sed`/`python` and verify with
  `git diff`.

  **A sparse worktree cannot rebase.** The same deletions read as unstaged
  changes, so `git rebase origin/<base>` refuses before it starts. Confirm the
  diff holds no insertions, `git checkout HEAD -- .`, then rebase — recipe in
  [`reference/merge-api-and-rebase-traps.md`](reference/merge-api-and-rebase-traps.md).
- **A full `git worktree add` can exceed the 180 s terminal timeout on this
  repo and leave an unregistered partial directory (2026-12-31).** The add
  writes files but dies before writing `<dir>/.git` / registering the
  worktree, so `git worktree list` does not show it, `git worktree prune`
  cannot help, and `git -C <dir> rev-parse` silently falls through to the
  enclosing worktree (it reported the parent's git dir). Check
  `ls <dir>/.git` before trusting `git -C`; remove the partial dir with
  `rm -rf` (it is `.gitignore`d via `.wt-*/`) and use the sparse
  `--no-checkout` recipe, or the shared worktree when it is clean, instead.
- **If unrecognized dirty files appear mid-task, leave the shared worktree
  (2026-12-02).** Two `git status` calls minutes apart went from clean to 14
  modified files under another agent's scope. Do not switch branches, stage,
  or revert anything there. Create an isolated worktree from the base, do the
  edit and commit there, then confirm the shared tree's file list is
  unchanged. A branch label switched under another agent is the hazard this
  recipe exists to avoid.

- **If the blocker is byte-identical to the incoming blob, skip the worktree
  (2026-12-02).** A foreign edit that already landed upstream does not need a
  throwaway tree. Prove the bytes, stash only that path, switch, drop the stash:

  ```sh
  git hash-object <path>                        # working copy
  git ls-tree origin/alpha-working -- <path>    # incoming blob (MSYS-safe)
  git stash push -m redundant -- <path>
  git switch -c feat/<track>-<descriptor> origin/alpha-working
  git stash drop                                # NOT pop — the target has it
  ```

  `git switch` refuses on any index/worktree difference *even when the result
  would be identical*, so the stash is what unlocks it. `stash pop` is wrong
  here: the target already contains the change, so it conflicts or reports
  "already applied". Drop it, then confirm the file is no longer in
  `git status` and its blob still matches. If the hashes **differ**, do not use
  this path — that is real work, and it belongs in the worktree recipe above.

- **Derive the allowlist from the call graph, not the delivery tree
  (2026-11-17).** A parity PR staged `docker/laravel/app-skeleton/**` because
  that is where its pages live, and missed `lib/core/**`, where the same feature
  added a value object and four provider methods. The container suite passed — it
  runs the dirty worktree — while CI failed eight tests with
  `Class "Nvoos\Core\Domain\ValueObject\ProviderConnectivity" not found`, the
  class having never been committed. For a change that spans packages, read
  `git status` over the whole repo as the *inventory* (staging still goes through
  the allowlist) and reconcile the two before committing: every path outside the
  allowlist is either another agent's work or a missed dependency.

- **A file list is not a port — prove it with a tree diff (2026-11-26).** A
  handoff enumerated "7 patched + 4 string-patched + 11 new" and was wrong
  twice over: `lib/gate.ts` (+39/−1 — the fields the new module imported) and
  eight further files (`deploy-config.ts`, `copy/en.ts`, four tests,
  `scaffold.test.ts`) never crossed. `tsc --noEmit` caught the first at once
  (`Property 'retryAfter' does not exist on type 'BridgeGateState'`); only a
  tree diff caught the rest:

  ```sh
  diff -rq --exclude=node_modules --exclude=dist --exclude=.astro \
    <source-tree> <worktree>/<same-tree>
  ```

  Then prove each residual difference is header-only before dismissing it — a
  repo-wide `+1` SPDX sweep is indistinguishable from a real change in a file
  list:

  ```sh
  diff --unified=0 <a> <b> | grep -E '^[+-]' | grep -vE '^(\+\+\+|---)' \
    | grep -v SPDX-License-Identifier      # empty = header-only
  ```

  Two traps this exposed. (1) Copying a file from a branch whose **HEAD had
  stripped** the SPDX line silently re-breaks the docs contract — `ts:examples`
  allows `missing_spdx` of **0** — so restore the header from the base, never
  from the source worktree. (2) A multi-file `head`/`diff` loop in this shell
  **interleaves** its output: two intact `.astro` files read back as one
  corrupted file. Verify one file at a time with `cat -A` before "fixing" a
  phantom.

- **`.git` inside a worktree is a FILE, not a directory** (a pointer into
  `.git/worktrees/<name>`). Writing scratch to `<worktree>/.git/msg.txt` fails
  with "parent directory doesn't exist" — keep scratch in `/tmp`.
- **`/tmp` is MSYS-only.** Windows Python cannot read `/tmp/mine.txt`
  (`FileNotFoundError`); pipe the list on stdin, or read it from the sh side.
  **The write direction is worse because it succeeds silently**: Python's
  `open('/tmp/x', 'w')` resolves `/tmp` against the *current drive*, so the file
  lands in `F:\tmp\x` and the later sh `read < /tmp/x` fails with "No such file
  or directory" — the write never raised. When a script writes a path and a
  shell step consumes it, pass an explicit drive-qualified path
  (`F:/tmp/x`) to both.
- **Reap only what is provably disposable.** Before
  `git worktree remove <path>`, require *both*
  `git -C <path> status --porcelain` empty **and**
  `git -C <path> rev-list --count '@{u}..HEAD'` = 0. That count only answers
  "is the branch pushed" — it is **not** a merge proof in this squash-merge
  repo; see the PR-state bullet below. A detached HEAD has no
  upstream, so it can never pass — report it and leave it. A branch pushed
  with an explicit refspec (`git push origin <branch>:refs/heads/<branch>`,
  no `-u`) also has no `@{u}` even when the remote ref is current; substitute
  `git ls-remote origin refs/heads/<branch>` == `git rev-parse HEAD`. Removing
  a clean, pushed worktree loses nothing (the branch survives on `origin`);
  removing a dirty one destroys work that exists nowhere else. Use `--force`
  only to get past genuinely ignored files such as `.env`, never to override a
  dirty status — and **not** for `vendor/`, which is tracked here (see the
  next bullet).
- **"Merged" is a PR-state question here, never an ancestry question
  (2026-12-27).** Every PR lands by squash, so a branch's commits are never
  ancestors of `alpha-working` — `git merge-base --is-ancestor <sha>
  origin/alpha-working` answering "no" proves nothing. The clone is shallow
  (`git rev-parse --is-shallow-repository` = true), so
  `origin/alpha-working..<branch>` is also garbage for branches older than the
  shallow cut-off: no merge base, and `branch -vv` reports "ahead 76,
  behind 783" for a branch that is just old `alpha-working`. Decide from PR
  state and content:

  ```sh
  gh pr list --repo nvdigitalsolutions/mcp-ai-wpoos --head <branch> --state all \
    --json number,state,headRefOid \
    --jq 'map("\(.number):\(.state):\(.headRefOid[0:10])") | join(",")'
  ```

  `MERGED` + `headRefOid` == local `HEAD` = fully merged. A branch can carry
  several PRs (list > 1; any matching SHA counts). A rebased or duplicate tip
  has a different SHA but the same subject —
  `git log origin/alpha-working --oneline --grep="<subject>" | wc -l` finds
  it. `gh api repos/<o>/<r>/commits/<sha>` answering **422 "No commit found
  for SHA"** means the commit was never pushed: unmerged local work, keep
  the worktree (caught `chore/wpcs-addons-other-cleanup`, 2026-12-27). Patch
  presence test: `git show <commit> --format='' | git apply --check --reverse -`
  (exit 0 = patch present; it conflicts when later edits touched the same
  lines, so fall back to subject grep + file compare).
- **Every worktree-loop git call needs `git -C "$p"` (2026-12-27).** A loop
  that ran bare `git merge-base --is-ancestor HEAD origin/alpha-working`
  resolved `HEAD` in the *main* worktree for all 27 rows and called every
  entry MERGED. Use `sha=$(git -C "$p" rev-parse HEAD)`. Parse
  `git worktree list --porcelain` with awk — blank lines break `paste - -`:
  `awk '/^worktree /{w=substr($0,10)} /^branch /{print w "\t" substr($0,19)}'`
  (19, not 18 — 18 keeps a leading `/` on the branch name).
- **Windows leftovers after `git worktree remove` include an empty locked dir
  (2026-12-27).** `remove` can return **exit 0** while the directory is still
  on disk (`.wt-okf-fix`), or deregister the tree and leave an empty directory
  held by another process — `Device or resource busy` from both `rm -rf` and
  `Remove-Item -Recurse -Force` (`.wt-forge-fp`; an editor watcher). Check
  `ls -d <path>` and `ls -A <path> | wc -l` first: non-empty clean → `rm -rf`;
  empty → `rmdir`, and if busy just report it (harmless). Unregistered `.wt-*`
  leftovers (`.wt-dependabot` empty dirs, `.wt-mwpy-221`) are `.gitignore`d
  (`.wt-*/`), so they never show in `git status` — `rm -rf` them. Removing
  multi-GB trees (vendor/node_modules) is slow: a 9-worktree loop timed out
  the 300 s terminal; run removals one at a time or raise the timeout.
- **`git worktree remove` can deregister then fail to delete (Windows,
  2026-12-02).** A `Permission denied` while deleting leaves the tree
  half-removed: the worktree is no longer registered (a retry answers
  `fatal: '<path>' is not a working tree`) but the files remain. Once
  `git -C <path> status --porcelain` is empty and
  `git -C <path> rev-list --count '@{u}..HEAD'` is 0 (branch pushed), finish
  with `rm -rf <path>` + `git worktree prune`. Verified on
  `.wt-forge-preview-fix`. **Sometimes the directory is gone by the time you
  look (2026-12-21)**: the `Permission denied` came from a late file lock, but
  the next `ls`/`git worktree list` already showed the tree deregistered and
  absent (the lock released and the delete finished). Do not `rm -rf` a path
  that no longer exists or assume the half-removed state — re-check
  `ls -d <path>` and `git worktree list | grep <name>` first, then
  `git worktree prune` and delete the now-unneeded local branch
  (`git branch -D <fix-branch>`) if its commit is already on the PR branch.
- **`vendor/` is partly TRACKED here — never prune it, and never `rm -rf` a
  junction** (2026-11-20). `git ls-files vendor | wc -l` = **810**, so the
  familiar "`--force` gets past ignored `vendor/`" does not apply: pruning it
  becomes 810 deletions in `git status`, and committing that removes the vendored
  tree from every checkout. The trap arrived from the other direction — a fresh
  worktree could not run PHPUnit because its `vendor/` was an 8-file partial, and
  pointing it at another checkout looked harmless:
  `cmd //c "mklink /J vendor F:\GITHUB\<checkout>\vendor"`. Creating the junction
  is harmless; **undoing it with POSIX `rm` is not** — `rm -rf vendor` follows a
  Windows junction and empties the *target*, i.e. the other checkout's vendor.
  Remove the link with `cmd //c "rmdir vendor"` (link only), then
  `git checkout -- vendor` if the tracked subset shows up as deletions, and
  confirm the target still has its files. Do not leave the junction behind
  either: it makes the worktree silently depend on a checkout another agent may
  move or delete.
- **Never delete a worktree outside the repo root** (e.g.
  `F:/GITHUB/worktrees/…`) or one on a branch you did not create — those belong
  to other agents' sessions. Enumerate with
  `git worktree list --porcelain` before removing anything, and report what you
  deliberately left behind.
- **Editor file tools are rooted at the open project, not at a sibling
  worktree (2026-11-26).** With the editor open on
  `stark-linden/mcp-ai-wpoos`, an `edit_file` on `docs/...` silently wrote to
  that shared tree; `../mcp-ai-wpoos-166/...` is outside the allowed roots and
  cannot be addressed at all. Write to a second worktree with an absolute
  filesystem-tool path (`F:/GITHUB/worktrees/mcp-ai-wpoos/<worktree>/...`), then
  prove it with `grep -c <marker> <absolute path>`. Recovery for a mis-targeted
  edit: reverse it in the shared tree, then re-apply at the absolute path.

## Windows reserved-name artifacts (learned 2026-10-29)

A stray untracked file literally named `nul` (Windows reserved device name)
can appear in the repo root. Two failure modes follow:

- **`git stash push -u` aborts partway** with `failed to remove nul:
  Permission denied` — the stash IS saved, but tracked files stay modified
  and the untracked files get hidden in the stash's third parent.
  Recovery: list with `git ls-tree -r --name-only "stash@{N}^3"` and restore
  with `git checkout "stash@{N}^3" -- <paths>` (exclude `test-results/`).
  When only a few tracked files block a branch switch onto a moved base,
  the lighter tool is a pathspec stash: `git stash push -m <msg> -- <paths>`,
  switch, then `git checkout stash@{0} -- <paths>`.
- **Deleting the file itself:** normal `rm`/`del` fail (device semantics).
  Write a tiny `.ps1` using `Remove-Item -LiteralPath "\\?\<abs-path>"`
  (forward slashes OK after the prefix) and run it with
  `powershell -NoProfile -ExecutionPolicy Bypass -File` — inline `-Command`
  calls get the backslashes mangled by the sh layer. Never stage it —
  explicit staging (above) keeps it out of commits.

## Windows sh-shell gotchas (learned 2026-11-01, gateway session)
- **Python's text-mode stdout rewrites `\n` to `\r\n` on Windows** (2026-11-30).
  A `python -c "...print(...)"` round-trip of a repo file silently wrote CRLF into
  a workflow, which would have re-broken an unrelated regex. For any file rewrite
  use `sys.stdin.buffer.read()` / `sys.stdout.buffer.write(...)`, then prove it
  by counting CR bytes with node — `grep -c $'\r'` returned line-count-sized
  false positives on CR-free files in the 2026-12-31 session (this sh does not
  expand `$'\r'` the way bash does):
  `node -e "console.log(require('fs').readFileSync(process.argv[1]).filter(b=>b===13).length)" FILE`.

- The terminal runs **sh, not cmd**: `copy` does not exist — use `cp`;
  `del`/`ren` are `rm`/`mv`.
- **`&&` / `||` do not exist in Windows PowerShell 5.1 (2026-12-24).**
  A user pasting `cd packages/x && npm publish` into PowerShell gets
  `The token '&&' is not a valid statement separator in this version`. Give
  Windows users **separate lines** (or `;`) instead of `&&` when handing them
  commands. The agent's own terminal is sh so `&&` works there — the mismatch is
  only in copy-paste instructions to a PowerShell user.
- **`npm publish` on an account with 2FA (auth-and-writes) returns `EOTP`
  (2026-12-24).** The error prints `https://www.npmjs.com/auth/cli/<id>` — but
  under this terminal/tool the **id and the `done?authId=` are masked as `***`**
  (both stdout and the npm debug log), so the agent cannot open or relay the URL.
  Even a valid `_authToken` in `~/.npmrc` still hits EOTP; it is per-session.
  Ways through: (a) the operator runs `npm publish --otp=<6-digit>` themselves,
  (b) they paste the OTP to the agent, or (c) they set the token's 2FA policy to
  "authorization only" / create a bypass-2FA token. After a publish that says
  "being processed", re-check `npm view <pkg> version` — a 202 can take minutes
  to appear, or silently drop (re-run with `--otp` if it stays 404 after a few
  minutes). `npm view <scoped-pkg> version` → 404 for a new scoped package is
  normal until the first publish lands; the pack check is `npm publish --dry-run`.
- **`powershell -Command` inline strings get `$var` interpolated away by the
  sh layer** (every `$i` vanished → parser errors). Write a `.ps1` file and
  run `powershell -NoProfile -ExecutionPolicy Bypass -File`, or do it in
  node instead (e.g. JPEG/PNG dimension sniffing from the file header — no
  deps needed).
- **Inline `python -c` with backslash strings gets mangled the same way
  (2026-11-04):** `'\\'` in an inline `python -c` arrives as `'\'` and
  the script dies mid-parse (SyntaxError). Write the script to a `.py`
  file and run `python <file>` — same pattern as the `.ps1` rule (the
  110 bridge-zip packaging script was built this way).
- **Never pipe a validation gate through `grep`/`head` — the exit code is
  the gate (2026-11-04 CI-blocker):** `astro check 2>&1 | grep ... | head -3`
  masked a real failure (3 `className` type errors in an `.astro` template
  shipped to alpha-working; the sync workflow's `astro check` step failed
  on them) because the pipe chain exited 0 and the error lines were beyond
  `head`. Also: a BARE `npx astro build` does NOT type-check — only the
  full `npm run build` chain (or `astro check` itself) does. Discipline:
  `cmd > log 2>&1; echo "exit: $?"; tail log` and assert 0 explicitly
  before claiming a gate green.
- **`2>nul` under sh creates a real `nul` FILE (2026-11-04):** a Windows
  habit like `dir ... 2>nul` in the sh shell redirects stderr to an
  untracked file literally named `nul` in the repo root. It never rides
  commits (pathspec discipline), but remove it: PowerShell
  `Test-Path -LiteralPath '\\?\<abs>\nul'` returns FALSE (the
  MSYS-created file is not the device path) — node removes it:
  `node -e "fs.rmSync('nul',{force:true})"`.
- `findstr /C:"..."` quoting breaks under sh — pipe to node for filtering
  or use the terminal tool's `tail_lines`.
- **`git show <ref>:<path>` is mangled by MSYS path conversion (2026-11-26).**
  `git show origin/alpha-working:.github/docs-scopes.json` arrives as
  `origin\alpha-working;.github\docs-scopes.json` → "ambiguous argument".
  Keep the ref and the path as separate arguments — `git grep <ref> -- <path>`
  — or prefix `MSYS_NO_PATHCONV=1`. `git -C <worktree> …` is unaffected.
  **`git rev-parse <ref>:<path>` fails identically** (exit 128, same
  `origin\…;…` mangling) — use `git ls-tree <ref> -- <path>` instead, which
  takes the path as a separate argument and prints the blob id, so it also
  works for byte-identity proofs without setting the env var.
- `node --test <directory>` does **not** recurse on this setup (runs one
  file) — pass explicit files or the package's `npm test` script.
- **Windows-reserved names:** see the `nul`-artifact section above (same
  `powershell -File` pattern applies).
- **Files whose names begin with `-`** (a stray `--target` from a mis-parsed
  `npm run build -- --target`): plain `rm --target` fails with
  `rm: unknown option` — use the double-dash form `rm -- --target` (the
  error message itself suggests it).
- **Multi-paragraph `git commit -m` bodies with embedded quotes corrupt easily
  at the sh boundary (2026-11-13):** a body quoting a separator
  (`", parakeet"`) landed in the commit as `"$"` — a `"` next to `$` inside a
  double-quoted `-m` is not preserved the way you wrote it. Write the body to a
  file and commit with `-F` (`git commit -F /tmp/msg.txt`,
  `git commit --amend -F /tmp/msg.txt`), then confirm with
  `git --no-pager log -1 --format=%B` **before** pushing. Amending is safe
  pre-push; a corrupt message that reaches the remote needs a force-push.
- **Windows junctions are invisible to `os.path.islink()`, and `cmd //c` does not
  survive this shell (2026-11-16).** Sharing a sibling worktree's `vendor` with
  `ln -s` can create a **junction** rather than a symlink: native Windows Python
  reports
  `os.path.islink()` → `False`, but `os.path.realpath()` resolves to the target,
  which is the reliable detection. `MSYS_NO_PATHCONV=1 cmd //c rmdir "F:\…"`
  prints the cmd banner and opens an interactive prompt instead of running.
  Removal that cannot touch the target:
  `python -c "import os; os.rmdir(r'F:\…\vendor')"` — `os.rmdir` unlinks a
  reparse point and refuses a real non-empty directory. Verify the source tree
  still has its files afterwards. **`ln -s` is not reliable either way:** the
  same command sometimes produces a junction and sometimes a silent **deep
  copy** — a 108 MB `node_modules` was duplicated in seconds, and the tells were
  `os.rmdir()` refusing ("directory is not empty") and `os.path.realpath()`
  resolving *inside* the worktree instead of at the source. Check realpath after
  every `ln -s` of a directory: if it stays inside your own tree you got a copy,
  so `rm -rf` is both safe and necessary — the original was never linked.

- **A multi-line console dump can interleave and read as file corruption
  (2026-11-21).** Two "corrupted files" in one session were both false alarms.
  A `sed -n '128,140p;175,190p'` printed its two ranges back-to-back, so the
  output looked like it jumped mid-table; a large contiguous `sed`/`awk` dump
  came back with lines interleaved, making a healthy 677 KB proposal look
  shuffled and truncated. A controlled `python` truncate-write on a copy then
  produced exactly **one hunk, +1 / -1**, proving the write path was never at
  fault. Discipline: never diagnose damage from an eyeballed dump — confirm
  with outputs that cannot interleave: `git hash-object <f>` against
  `git rev-parse HEAD:<path>` (equal = file matches its blob),
  `git --no-pager diff --no-index --numstat A B`, `wc -c`, and `grep -c`.
  `git checkout -- <file>` on a healthy file is harmless, so the recovery
  habit is fine; the *diagnosis* is what needs the cheap check first.

- **Executable bits are not set by `chmod` on this Windows checkout
  (2026-12-03).** `chmod +x gate.sh` still staged as `100644` because
  `core.filemode` is false. Set it in the index:
  `git update-index --chmod=+x <path>`, amend (or commit), and confirm
  `git ls-files --stage <path>` shows `100755`.

## Pathspec commits, shared-index races, workflow YAML (learned 2026-11-02, Cognition rebrand session)

- **`git commit -- <paths>` traps:** options (`-m`) must come BEFORE the
  `--` separator — `git commit -m "msg" -- <paths>`; after `--` they are
  parsed as pathspecs. New **untracked** files must be `git add`-ed first:
  the pathspec commit form only covers tracked/staged paths.
- **The shared index can change mid-session.** Another agent can stage files
  between two of your `git status` checks (the proposals README went from
  unstaged to staged mid-session). Commit with explicit pathspecs even when
  you staged explicitly — foreign staged files can never ride along.
- **A foreign staged file blocks `git cherry-pick`** — the merge machinery
  requires a clean index (unstaged edits on unrelated paths are fine; ANY
  staged file refuses with "your local changes would be overwritten by
  cherry-pick"). Workaround that never touches the other agent's staging:
  `git diff <parent> <commit> | git apply --check -` (prove it first), then
  `git diff <parent> <commit> | git apply -` + an explicit-pathspec commit.
- **The owner can merge before your last push lands** — the squash then
  captures the pre-push head and your fix misses the merge (the #7389
  follow-up was exactly this). Before assuming "branch head = merged",
  verify the merged blob (`MSYS_NO_PATHCONV=1 git show
  origin/<base>:<path>`); carry any delta in a fresh PR from the updated
  base.
- **MSYS mangles `rev:path` colons even inside double quotes** —
  `git show "branch:path"` becomes `branch;path` and fails as ambiguous.
  Use `MSYS_NO_PATHCONV=1 git show "branch:path"`.
- **Fuzzy file edits can splice YAML silently.** A fuzzy edit on a workflow
  YAML duplicated a step mapping (left a `- name:` with no `run`/`uses`);
  only the PR's workflow-parse check caught it. After editing any
  `.github/workflows/*.yml`, re-read the **branch blob**
  (`MSYS_NO_PATHCONV=1 git show <branch>:<file>`) and parse-validate with
  `node -e` + `js-yaml` (available in the repo root's node_modules) — assert
  every step has `run` or `uses`. Cheap insurance before pushing.
- **`index.lock` lives in the worktree's admin dir, and a nested worktree
  hides where that is.** When the shared checkout is itself a linked worktree
  (`.git` is a *file*), `git rev-parse --git-dir` from inside `.wt-<task>`
  returns `<main>/.git/worktrees/<name>`, where `<name>` is the directory
  basename with the **leading dot stripped** (`.wt-db-p7` → `-wt-db-p7`). A
  failed `git add` leaves a 0-byte lock there. Remove it via that path:
  `rm -f "$(git -C .wt-<task> rev-parse --git-dir)/index.lock"`. Guessing
  `.git/worktrees/...` relative to the worktree fails, and `rm -f` on a
  non-existent path is a silent success — so the next `git add` fails
  identically and looks like a stuck process.
- **Dispatching a workflow that exists only on a non-default branch:** the
  filename form of the workflow id accepts any ref —
  `gh api -X POST "repos/<o>/<r>/actions/workflows/<file>.yml/dispatches"
  -f ref=<branch>` (reinforces the `gh workflow run` 404 gotcha below).
- **Check a release workflow's job `if:` gates before dispatching on a PR
  branch (2026-12-10).** `build-nvdigital-oos-wporg.yml` publishes ZIPs only
  for `main`, `alpha-working`, and tag refs, but its release job runs
  whenever `inputs.create_release` is true (the default). Validate a branch
  with `gh workflow run build-nvdigital-oos-wporg.yml --ref <branch> -f
  create_release=false`: the build job runs the real gate with no publish
  and no tag.
  **BUT the workflow must be REGISTERED** (2026-11-02, npm-deprecate.yml):
  a dispatch-ONLY workflow on a non-default ref 404s on dispatch even via
  the API form — GitHub never registers it because no push event ever runs
  it. Fix: give it a self-referential push trigger
  (`push: branches: [main, alpha-working], paths:
  ['.github/workflows/<file>.yml']`) and guard the real step with
  `if: github.event_name == 'workflow_dispatch'` — then dispatch on
  `ref=alpha-working` succeeds.
- **`gh api -F` treats values starting with `@` as file paths** — a scope
  name like `inputs[package]=@nvdigitalsolutions/...` fails with
  `error parsing "inputs[package]" value: open nvdigitalsolutions/...`.
  Use `--input -` with a JSON body on stdin instead:
  `gh api --method POST "<endpoint>" --input - <<'JSON' … JSON`.

## CI checkout on a ~39 GB repo (2026-11-26)

`git count-objects -vH` reports **38.7 GiB** packed for 2,136 commits, so
`actions/checkout` with `fetch-depth: 0` cannot finish: the new `Docs Contract`
job sat in **Checkout repository for 20+ minutes** and had to be cancelled. By
2026-11-28 the pack was **68 GiB**, which is why every full clone in CI is a
non-starter.

**Mirror syncs must snapshot, never `git subtree split`.** A `subtree split`
needs full history, so it forces `fetch-depth: 0` and stalls in Checkout (hit
twice on `sync-nvoos-design-system.yml`: 10m21s and 8m6s, both cancelled). A
mirror sync only needs HEAD's tree:

```yaml
- uses: actions/checkout@v4
  with: { fetch-depth: 1 }
# ...
run: |
  TREE="$(git rev-parse HEAD:addons/<slug>)"
  SYNC_COMMIT="$(printf '%s\n' "$MSG" | git commit-tree "$TREE")"
  git push --force "$MIRROR_URL" "$SYNC_COMMIT:refs/heads/main"
```

Copy `sync-nvoos-cognition.yml` rather than hand-rolling it: it also unsets the
`http.https://github.com/.extraheader` that GITHUB_TOKEN leaves behind (it
overrides the token URL and every push 403s), and the fully-qualified
destination creates `main` on an empty mirror. Of the 25 `sync-*.yml` files
in the repo, **19 still use the subtree-split pattern** and will stall the same
way the next time one runs — convert them to the snapshot shape when you touch
them.

Use depth 1 and fetch the base explicitly for diff jobs:

```yaml
with:
  fetch-depth: 1
# ...
run: git fetch --no-tags --depth=1 origin ${{ github.base_ref }}:refs/remotes/origin/${{ github.base_ref }}
```

A three-dot diff (`base...HEAD`) needs a merge base, which a shallow clone does
not have, so "new files since base" logic must fall back to a two-dot tree diff:
`git diff --diff-filter=A --no-renames <base> HEAD`. Detect the clone with
`git rev-parse --is-shallow-repository`. The gate itself is
`php bin/check-file-docs.php --strict`; the rules live in
`docs/developer/file-header-convention.md`.

## Rewriting commit messages and the nvoos-core mirror (2026-11-30)

Moved to [`reference/commit-identity-and-mirror.md`](reference/commit-identity-and-mirror.md) — commit-identity gate, force-push footguns, PR-body backtick hazard.

## PR hygiene

- PR body states: what changed, validation actually run (with counts), and —
  for stacked PRs — the parent PR number and that the diff delta is the last
  commit.
- Don't claim validation that wasn't run. Reference files by project-relative
  path.
- **`gh pr create --body` mangles backticks.** Always write the body to a file
  and pass `--body-file`: `/tmp/` is gitignored, so a scratch body there never
  risks being committed. Delete it after the PR opens.
- **Run the licence gate before pushing new files.** `bash
  bin/check-license-boundary.sh` enforces per-tree licence headers: `lib/core/src`
  must be **MIT** (a GPL `SPDX-License-Identifier` there fails with
  `lib/core/src contains files declaring GPL (package is MIT)`), `includes/`
  GPL-only, `addons/pro/includes` + `addons/pro/lib/database` + `addons/canvas`
  Proprietary-only. The gate reads **both** the WPCS `@license` tag and
  `SPDX-License-Identifier`, and fails any file carrying **more than one SPDX
  tag** — under REUSE/SPDX multiple tags are a conjunction, not a choice, so a
  stale `GPL-3.0-or-later` left beside `LicenseRef-Proprietary` grants GPL
  rights on that file. `bin/add-spdx-headers.php` replaces the SPDX paragraph
  instead of appending a second one; run it on a new tree, then re-run the gate.
  The map is [`LICENSING.md`](../../../LICENSING.md). The `Licence boundary
  intact` check fails in ~20 s, so this is the cheapest CI failure to prevent —
  and the easiest to misdiagnose as a code problem when the diff is only a
  docblock.
- **`git diff --cached` on a temp index compares against HEAD, not the commit's
  parent (2026-12-09).** After
  `GIT_INDEX_FILE=… git read-tree origin/alpha-working` the temp index holds the
  base tree, so `--cached` lists the whole gap between the *local* HEAD and that
  base — 268 files on this repo — even when the tree holds only your paths.
  Verify the commit with
  `git --no-pager diff-tree -r --name-status origin/alpha-working <commit>`
  (88 files was the real delta: header-only PHP plus docs).
- **Check the PR is still open before re-cutting it (2026-12-09).** The owner
  merges quickly; `gh pr view <n> --json state` answered `MERGED` minutes after
  a PR opened. Never open a duplicate branch and PR for work that already
  landed — verify by content (`git ls-tree origin/alpha-working -- <path>`)
  and fix any post-merge check failure forward on a fresh one-line PR.
- **The docs contract gate is the second-cheapest failure.** `php
  bin/check-file-docs.php --new-files-only --strict --base=origin/alpha-working`
  checks every new TS/JS/Astro/Rust file for an SPDX line and a purpose header
  (`@fileoverview` / `//!`). `--explain=<file>` says which check failed. The
  budget is `.github/docs-budget.json`; never raise it without
  `--allow-increase` and a reason. `--folder-docs` checks the Rust non-module
  READMEs. Proposal 166 /
  [`docs/developer/file-header-convention.md`](../../../docs/developer/file-header-convention.md).
  Details that decide whether it passes (2026-11-26): `//!` is **Rust-only** —
  TS/JS/Astro need the literal `@fileoverview` or `@file` tag, and the repo's
  older `// ---` blocks do **not** count even though ~750 legacy ones are
  tolerated by the ratchet; the bar is 2 meaningful lines (**1** for
  `test`/`config`), each ≥20 chars, and the first must not be just the
  filename; `--json` returns **scope totals only** (no per-file detail — a
  dead end), so use `--explain=<file>`. `Documentation contract` and
  `Licence boundary intact` can go red from one root cause, because the licence
  workflow re-runs the same contract — read both logs before fixing twice.
- **The docs contract lies in BOTH directions** (2026-12-01, Proposal 174
  Phases 3 and 5). It enumerates from the git index but reads file content from
  the worktree, so any index/worktree disagreement produces a wrong answer:
  - **False green.** Files whose working copy differs from the index are
    skipped, so a brand-new untracked folder reports `New files: 0, violations:
    0`. `--new-files-only` is worse — it computes `git diff`, so untracked files
    are invisible to it. **Staging them is not enough** (2026-12-02): `--base`
    mode diffs `base...HEAD`, which is committed history only, so a fully staged
    new file still reports `New files: 0`. The simplest correct sequence is to
    **commit first, then run the gate** — it then sees the real set (a run that
    hid everything until commit went `9 files, 2 violations`, both genuine
    missing-`@fileoverview`). Alternatively stage the folder into a scratch index
    (`GIT_INDEX_FILE=<gitdir>/tmp-idx git read-tree origin/alpha-working`, then
    `git add -- <paths>`) and run `--strict --allow-dirty`; that is the run that
    actually checks them (it moved `ts:addons` 887 → 901).
  - **False red.** The inverse: enumerate from an index built on
    `origin/alpha-working` while the worktree sits on an older commit, and the
    gate counts a file it sees in the index but cannot read on disk —
    `ts:packages spdx_missing=1` for a file whose blob has both headers.
  - **The tells.** `--explain=<file>` answering `Not in scope` means the file
    is **untracked *or* dirty** — `build_inventory()` drops everything in
    `dirty_files()` unless `--allow-dirty` is passed, so `--explain` on a
    perfectly normal *tracked, modified* file reports `Not in scope` too. Pass
    `--allow-dirty --explain=<file>` before concluding a file is exempt. And a
    red result is only trustworthy when
    `git rev-list --left-right --count origin/<base>...HEAD` is `0 0` — check
    that before "fixing" a file that is already correct.
  - **Read the scope table, not the exit code.** `files=` moving is the signal
    that new files entered scope; `spdx_missing` / `overview_missing` moving
    says how many are wrong.

### Format-check drift - verify the toolchain and the commit (2026-11-04)

- A "fmt green" claim goes stale when files are edited after the last
  `cargo fmt` run - the dictate CI fmt failure (#7425 follow-up) was
  exactly this, not a rustfmt version mismatch. Before opening a PR,
  re-run `cargo fmt --check` with the same toolchain the CI action uses
  (`dtolnay/rust-toolchain@stable` == rustup stable). A blocked rustup
  self-update silently pins you to an older toolchain - delete the stale
  `~/.cargo/bin/cargo-miri.exe` hardlink and re-run `rustup update stable`.
- When triaging a failed run's diff, confirm which commit it actually
  tested: `gh run list --workflow <file> --json headSha,displayTitle,
  conclusion` - a force-push between the run and your triage makes a
  pasted diff describe a commit you no longer have.

### A pasted CI log may describe a tree you no longer have (2026-11-14)

A failure screenshot can be hours old, or from a sibling app in the same
matrix. Before editing anything, prove it still exists:

1. **Is it even this PR?** `gh pr checks <n>` lists the PR's own checks. A
   workflow absent from that list belongs to another branch, another matrix
   entry, or a mirror repo.
2. **Is it still reachable?** `git merge-base --is-ancestor <failing-sha>
   origin/alpha-working`, then diff the files the failure implicates at that
   SHA against the worktree (`git show <sha>:<path>`). A byte-identical
   lockfile means the install inputs never changed — the run was stale.
3. Reproduce that exact tree before touching code.

Two shape traps: a `#13` in an Actions header is a **run number**, not a PR
number — do not go hunting for PR 13. And with `fail-fast: false`, one
failure signature can have several causes: `Typecheck SPA apps` runs both
`nvoos-pro-spa-vite` and `nvoos-complete-velocity`, and the identical
`TS2307` for `@xyflow/react` was a stale run in the first and a genuinely
missing dependency in the second.

### Stale worktree index: path-scoped `git diff` and one-hunk PRs (2027-01-02)

- **`git diff origin/alpha-working -- <path>` over-reports against a stale
  index.** Files that exist in `origin/alpha-working` but are untracked in the
  worktree index show as whole-file **deletions** (a plugin diff read
  `3413 deletions` for unchanged vendor assets and a checked-in verify script).
  Compare `git show origin/alpha-working:<path>` with the worktree file
  (`diff <(git show origin/alpha-working:<path>) <path>`), or build the tree in
  a temp index and check `git diff-tree -r --stat origin/alpha-working <tree>`
  — never trust the path-scoped `git diff` there.
- **Split a shared file per hunk before branching off `alpha-working`.** A
  worktree file (a README) can hold a hunk that belongs to another *open* PR;
  sending the whole worktree file would duplicate that hunk and conflict on
  merge. Build the PR's version from `git show origin/alpha-working:<path>` +
  only your edit in a small node script, then `git hash-object -w` and
  `GIT_INDEX_FILE=<idx> git update-index --add --cacheinfo 100644,<blob>,<path>`
  beside the files staged with `git add`.

## Post-merge CI triage — a MERGED PR can still fail (2026-11-09)

A workflow that runs on push to `alpha-working` (the `Sync nvoos-astro-*`
family) can fail *after* the PR is merged, on the merge commit itself. That
is a new forward-fix, never a revert: the code is on the branch and other
work has already stacked on it.

**Root cause to check first — is the workflow even PR-triggered?** Read its
`on:` block. `sync-nvoos-astro-velocity.yml` and
`sync-nvoos-astro-forge.yml` are **push-only** (`push` to
`main`/`alpha-working`, `repository_dispatch`, `workflow_dispatch`) — they
have **no `pull_request` trigger**, deliberately (they force-push a mirror
and must not run from a fork). So a green PR says *nothing* about them.
This is exactly how #7536 merged with 87 lint errors.

When the gate is push-only, **the only pre-merge validation is running the
workflow's own commands locally**. Don't approximate: open the workflow
file and execute each step's `run:` in order (lint → test → fixture drift →
build → bundle-staleness → smoke → e2e → LHCI), with the same env. Then
say so in the PR body — "the gate does not run on PRs; these were run
locally" — instead of implying the PR checks cover it.

1. **Find the commit the run tested.** `gh run list --workflow <file>
   --json databaseId,headSha,displayTitle,conclusion` and match `headSha`
   to `git log --oneline -3` on `alpha-working`. A force-push between the
   run and your triage means the pasted log describes a commit you no longer
   have.
2. **Read the failing step, not the job name.** `gh run view <id> --log-failed`
   gives the exact command and its stderr.
3. **Assume the cheapest cause first.** In this repo the post-merge failure
   class is almost always lint/format drift, not behaviour: a pre-merge
   `astro check` / `tsc` / unit run is a *different* toolchain from `eslint`
   and `wp-scripts`, and passing one proves nothing about the other.
4. **Fix forward on a fresh branch off the target.** `git switch -c
   fix/<what>-<why> origin/alpha-working`, apply the minimal fix, stage ONLY
   the affected files, commit, push, PR against `alpha-working`.
5. **Prove the fix is mechanical when it is.** For an auto-fixer (`eslint
   --fix`, `prettier --write`, `cargo fmt`), `git diff --ignore-all-space
   -- <file>` must be **empty** — that is the evidence the change is
   whitespace-only and cannot have altered behaviour. Paste that fact in the
   PR body, not just "lint passes".
6. **Re-run the checks the fix could have touched** (unit tests, type check)
   even though the diff is whitespace — cheap, and it catches the case where
   the auto-fixer reordered something semantic.
7. **A green CI run does not prove the DEPLOYED artifact is the new build.**
   CI builds and simulates; the host deploys separately, and incremental
   deploy hosts keep files that left the repo (2026-11-09: a route served
   nine-day-old build-time HTML through a restart *and* a redeploy, because an
   orphaned static file shadowed the SSR route). Verify the live artifact by
   fingerprint — e.g. compare `/_astro/<chunk>.<hash>.js` names, or an
   island's `client="…"` directive, against a local build. Restarting clears
   caches; it does not delete files.

### A workflow's own `git pull --rebase` conflict resolver can be the post-merge failure (2026-12-25)

`build-assets.yml` commits freshly built `build/*.zip` back to `alpha-working`,
pulling/rebase-ing first when the branch moved while it built. That merge
commit failed with a binary conflict in `build/toolkit-addons/*.zip`, and the
resolver itself then died:

- `git rebase --continue` → `Terminal is dumb, but EDITOR unset`. Set
  `GIT_EDITOR=true git rebase --continue` (the commit message already exists —
  no editor needed).
- During a rebase, `--ours` is the **upstream** commit and `--theirs` is the
  local (freshly built) commit being replayed. The step used
  `git checkout --ours build/*.zip`, which keeps upstream and *drops* the new
  artifact; resolve per conflicted path instead
  (`git diff --name-only --diff-filter=U`) — keep `--theirs` for
  `build/*.zip`, `assets/*.min.*`; take `--ours` for everything else.
- Shellcheck (via actionlint) flags overlapping `case` globs — `build/*.zip`
  in a `case` already matches nested paths (`build/toolkit-addons/x.zip`), so
  a following `build/toolkit-addons/*.zip` arm triggers SC2221/SC2222. Use one
  pattern.
- When a release's build workflow fails this way, the new `build/<slug>-v<ver>.zip`
  never lands — check `git ls-tree origin/alpha-working build/ | grep <slug>`
  after merge and add the ZIP (plus `.sha256`) by hand if missing (see
  `mcp-ai-wpoos-wporg-submission` → `reference/svn-release-runbook.md`).

### `eslint` `indent` + `SwitchCase: 0` (the 87-error shape)

This repo's ESLint (via `@wordpress/eslint-plugin`) sets `SwitchCase: 0`.
`case` labels therefore sit at the **same** indent as the `switch`, and each
case body is **+1 tab**. Authoring a `switch` at 2 tabs means `case` at 2
tabs, body at 3, nested block at 4. A `switch` nested one level deeper than
the author expects produces a uniform off-by-one across every line of the
switch — 87 errors from one mental slip, all fixed by `npx eslint src --fix`.

### `phpcs` on `lib/` — the no-files false green (2026-11-21)

There are **two** PHP style gates with **two different file lists**, and the
difference is invisible on the command line:

| ruleset | covers | excludes |
|---|---|---|
| `phpcs.xml.dist` (WPCS 3.0) | plugin trees (`includes/`, `addons/`, `assets/`) | `*/lib/*`, `*/docker/*` |
| `phpcs-laravel.xml.dist` (PSR-12) | its whole ruleset file list — **including `lib/core`, `lib/laravel-adapter` and `docker/laravel/app-skeleton`** | — |

So a `lib/core` change is **not** covered by `phpcs.xml.dist` at all, and the
CI step that catches it is the PSR-12 step, not "WordPress Coding Standards
(WPCS 3.0)".

**The trap.** Passing an explicit `lib/` path — absolute or relative — matches
the `*/lib/*` exclude. phpcs then processes **no files**, prints
`Run "phpcs --help" for usage information` and exits **3**. One session
reported "phpcs clean" repeatedly on three `lib/core` files carrying 55
violations between them, because the command was piped to `tail`: the exit
status came from `tail`, and the tail of a no-files run looks like a clean run.

**Never read phpcs through a pipe without its status.** Capture it as
`phpcs … ; echo EXIT=$?`, or `${PIPESTATUS[0]}` in bash. Exit 0 means clean;
exit 3 means *nothing was linted*, which is a failure of the command, not a
pass.

**Run it the way CI runs it.** The two gates are scoped differently, and that
is the part to copy exactly:

```bash
# plugin trees — CI lints ONLY the changed files, passed repo-relative
git diff --name-only --diff-filter=ACMR origin/alpha-working... -- '*.php' \
  | xargs -r vendor/bin/phpcs --standard=phpcs.xml.dist

# lib/ + docker/ — this is the step that actually lints lib/core.
# No path arguments: the ruleset's <file> list decides (1,168 files, ~35s).
vendor/bin/phpcs --standard=phpcs-laravel.xml.dist --error-severity=1 --warning-severity=8
```

Do **not** run `phpcs.xml.dist` across the whole tree as a local gate: it is
7,129 files, it needs `-d memory_limit=512M` to finish, and it reports
pre-existing findings that CI never sees because it scopes to changed files.

**Prove the file was linted.** Exit 0 *and* the file in scope. For a single
file the cheapest proof is a deliberate violation: break one line, confirm
phpcs reports it, revert. `--report=summary` is **not** proof — it prints no
count line when a run is clean.

**Auto-fix:** `vendor/bin/phpcbf --standard=phpcs-laravel.xml.dist <file>`
clears the whole class in one pass. When the change is spacing only, say so in
the PR body — `git diff --ignore-all-space -- <file>` empty is the evidence
(same rule as §5 above).

## Repairing a corrupt object store (2026-12-06)

`git fetch` failing with `fatal: pack has N unresolved deltas` /
`fatal: fetch-pack: invalid index-pack output`, or a push failing with
`unresolved deltas left after unpacking` / `unable to read <sha>`, is a **local
object-store** fault, not a network one. The server builds a thin pack against
objects it believes the client has; the client cannot resolve those bases.

Diagnose first — do not re-clone:

```bash
git fsck --connectivity-only --no-dangling --no-progress
```

The usual shape is a short list of `missing blob <sha>` lines (this repo had
nine, several 15 MB assets) plus commit-graph complaints about commits that a
history rewrite pruned. Restore each missing blob from the GitHub blobs API,
which serves any blob without a clone:

```bash
gh api repos/OWNER/REPO/git/blobs/<sha> --jq .content | base64 -d > /tmp/blob
git hash-object -w /tmp/blob      # must print <sha>
```

Then drop the derived commit-graph cache (safe; git rebuilds it) and re-check:

```bash
rm -rf .git/objects/info/commit-graph .git/objects/info/commit-graphs
git fsck --connectivity-only --no-dangling     # silent when clean
git fetch --prune origin                       # now succeeds
```

After the fetch, move the local branch without checking it out (safe only when
no worktree has it checked out — confirm with `git worktree list`):

```bash
git branch -f <branch> origin/<branch>
git rev-list --left-right --count <branch>...origin/<branch>   # 0  0
```

If `git branch -f` warns `branch.<name>.merge has multiple values`, collapse the
duplicates: `git config --unset-all branch.<name>.merge` then
`git config --add branch.<name>.merge refs/heads/<name>`.

**Sweep orphaned `tmp_pack_*` files.** A failed fetch leaves its partial pack in
`.git/objects/pack/tmp_pack_*`; nothing indexes or prunes it. This repo carried
29 of them from months of failures and a **71 GB** `.git`; deleting them freed
~30 GB with no effect on reachable objects. Delete only files older than the
newest in-flight fetch (`find … -name 'tmp_pack_*' -mtime +0 -delete`), and never
delete indexed `pack-*.pack`.

## Merging when the local worktree is dirty (2026-12-06)

`gh pr merge` switches the local branch to clean up and aborts with
`Please commit your changes or stash them before you switch branches.` when a
worktree is dirty — including another agent's work in a shared worktree. Merge
server-side and leave the local tree alone:

```bash
gh api -X PUT repos/OWNER/REPO/pulls/<n>/merge \
  -f merge_method=squash -f commit_title='<title> (#<n>)'
```

The server deletes the head branch; a following
`gh api -X DELETE repos/OWNER/REPO/git/refs/heads/<branch>` may answer 422
because it is already gone.

## Profile repo sync & living-graph rebuild

The profile living graph (`examples/nvoos-profile-graph`, Proposal 236) writes
into a second repository — `nvdigitalsolutions/nvdigitalsolutions`. The sync
commands, the profile-repo commit identity, workflow dispatch + live
verification, and the blobless/sparse-checkout traps that hang or collapse the
build are in [`reference/profile-repo-sync.md`](reference/profile-repo-sync.md).
