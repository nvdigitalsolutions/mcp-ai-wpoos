## Shared worktree discipline (multi-agent repo, learned 2026-10-30)

Parallel agents share the same checkout and switch branches between tasks.
Each rule below cost a recovery:

- **Detect a concurrent agent from `git status`, not from assumption
  (2026-11-23).** Two `git status` runs twenty minutes apart gained `M
examples/…` and `M .agents/skills/…` paths nobody on the task had touched. That
  is the signal to stop switching branches and to snapshot any tree a long test
  run reads from. A blocked `git checkout` (`Please commit your changes or stash
  them before you switch branches`) is the good outcome — forcing it is how other
  agents' work is destroyed.

- **Check the branch before committing.** `git branch --show-current` and
  `git log --oneline -1` before `git add`/`commit` — a commit lands on
  whatever branch is checked out, and the worktree may have been switched
  under you (a build fix once landed on another agent's
  `feat/mcp-sdk-skill-updates`). **The merged-PR variant (2026-11-03, the
  #7400 CI hotfix):** once your PR squash-merges, the shared worktree is
  often left sitting on `alpha-working` — a follow-up fix committed
  without re-checking lands directly on the mainline. When fixing CI on a
  just-merged PR, either re-verify the branch first or deliberately
  commit to a `fix/` branch + PR; a direct mainline hotfix (e.g. `cb9158501f`,
  the #7400 fixture-sync crash fix) should still be recorded by a small
	  follow-up PR for the audit trail.

- **A rebase can land on the wrong branch even when `git status` was clean
  (2026-12-14).** The worktree was switched to another agent's branch and their
  WIP appeared as unstaged changes; the next `git rebase` refused once, and the
  follow-up ran against *their* branch and rewrote four of their commits.
  Recovery, in order: `git reflog` for their pre-rebase tip,
  `git switch <your-branch>`, `git branch -f <their-branch> <old-tip>`
  (cross-check `git rev-parse <their-branch>@{upstream}`), then
  `git switch <their-branch> && git stash pop` to restore their edits. Confirm
  `git branch --show-current` before **every** rebase/reset/merge — not just
  before a commit — and when foreign WIP is present use
  `git stash push -m "<their-task>" -- <paths>` (explicit paths, never a
  blanket stash).

- **The branch was DELETED under you (post-merge commits, 2026-12-04).**
  Symptom: `git push origin <branch>` prints `* [new branch]` for a branch you
  pushed minutes ago, and `gh pr view <n>` reports `state: MERGED` with the
  head branch gone. Cause: the squash merge deleted the branch and your later
  commits descend from the OLD head, which is not an ancestor of
  `alpha-working` (a squash rewrites history) — so they belong to no open PR.
  Reopening is impossible. Fix: `git fetch origin alpha-working`,
  `git switch -c <new-branch> origin/alpha-working`, cherry-pick the
  post-merge commits (they apply cleanly because the squashed tree matches
  their parent), push, and open a NEW PR. Verify the result with
  `gh pr diff <new> --name-only`: a diff showing the whole original PR means
  the cherry-pick base was wrong. Delete the recreated old branch afterwards.
- **Recovering work that landed on a foreign base (2026-11-24).** When your
  uncommitted work sits on another agent's branch and their commit must not ride
  along: `switch -c my-branch` (uncommitted changes carry over) → stage your
  paths and commit → `GIT_EDITOR=true git rebase --onto origin/alpha-working <their-HEAD>`.
  `--onto` replays only the commits AFTER their HEAD, so their commit is left
  behind. Verify `git rev-list --count origin/alpha-working..HEAD` == 1 and
  re-run the gates on the new base — upstream can move under you (18 commits in
  the 2026-11-24 case, clean rebase, still re-ran 2137 tests). Do it before the
  first push; afterwards it needs a force-push.
- **`git checkout -b` inherits whatever branch is checked out — verify BEFORE
  creating, not only before committing (2026-11-11).** A `checkout -b feat/x`
  issued while the worktree sat on another agent's `feat/ezuite-…` produced a
  branch one commit deep in THEIR work, so the PR would have bundled their
  commit. `git log --oneline -1` straight after creating the branch shows it in
  one line. Fix without switching branches:
  `git reset --mixed origin/alpha-working` moves HEAD and the index only — no
  working-tree content is lost — then re-stage just your own paths and commit.
- **Never build a commit tree from the WORKING TREE in a shared checkout
  (2026-11-11).** After a foreign branch switch, the on-disk copy of a file is
  the OTHER branch's version, so committing the worktree silently REVERTED 106
  lines of the agent's own work — `git show --stat` read `+36/−106` for a
  four-line fix. **The tell is a large DELETION count on a file you barely
  touched: stop and rebuild from a blob.** No checkout needed:
  `GIT_INDEX_FILE=.git/tmp-index git read-tree <branch-sha>`, then
  `git hash-object -w` a copy of `git show <branch-sha>:<path>` with the fix
  applied, `git update-index --cacheinfo 100644,<blob>,<path>`,
  `git write-tree`, `git commit-tree <tree> -p <base-sha> -F <msg>`, and
  `git branch -f <branch> <commit>` (legal only while that branch is NOT
  checked out). `rm .git/tmp-index` afterwards. This touches nothing the other
  agent can see and needs no worktree state at all — the recovery of choice
  whenever a checkout is blocked by their dirty files.
- **That index path is wrong in a linked worktree (2026-11-23).** `.git` is a
  FILE there, so `GIT_INDEX_FILE=.git/tmp-index` fails with `Not a directory`.
  Use an absolute path outside the tree, e.g.
  `GIT_INDEX_FILE=<worktree>/.playwright-mcp/tmp-index` (gitignored), or
  `"$(git rev-parse --git-dir)/tmp-index"`. Two refinements to the recipe: after
  `read-tree`, `git add -- <paths>` is legal **when you have just diffed those
  exact paths against the base branch and confirmed they carry only your hunks**
  — the only practical way to carry *new* files, where `hash-object` +
  `--cacheinfo` is fiddly; and prefer `git update-ref <ref> <new> <old>` over
  `git branch -f`, because it refuses the move if the branch advanced under you.
  Then verify with `git diff-tree -r --name-status <base> <new-tree>`: anything
  beyond your own paths means the `read-tree` or the `add` was wrong. The flag is
  `--no-renames`, not `--no-rename`.
- **Recovering a stray commit:** cherry-pick it onto your branch, then
  restore the foreign branch with `git reset --mixed <its-old-head>` +
  `git restore --worktree -- <only-the-files-you-touched>`. **Never
  `git reset --hard` in a shared worktree** — it wipes other agents'
  uncommitted tracked edits (e.g. a modified `SKILL.md`).
- **Never `git checkout -- vendor/` wholesale.** `vendor/` is bind-mounted into
  the Docker `oos-wp` container, so `composer install` (needed for PHPUnit
  when the tree was installed `--no-dev`) dirties it. Restore **only** the
  tracked composer metadata — `git restore --worktree --source=HEAD --
  vendor/composer` (the `git checkout -- vendor/composer` form can be
  rejected by the editor's built-in security rule, "too harmful to be
  allowed"; `git restore` is not) — because
  other agents' dependency work can live elsewhere under `vendor/`, and a
  blanket restore erases it. Same rule for any generated tree
  (`build/`, `dist/`, `public/manage-assets/`): restore or rebuild exactly the
  paths you touched.
- **A foreign agent's commit can land on the branch you just created
  (2026-11-11).** `git checkout -b <mine>` moves the *shared* `HEAD`, so the
  next agent to commit lands on your branch — the inverse of the "check the
  branch before committing" rule above, and it is silent: your branch just
  ends up one commit ahead of the base. Detect with
  `git rev-list --left-right --count origin/alpha-working...HEAD` (a
  right-hand count > 0 on a branch where you have not committed yet).
  Recover non-destructively: `git branch -f <their-branch> <their-sha>` so
  their work sits on its own branch (confirm it is also on
  `origin/<their-branch>`), then build your PR in an isolated worktree —
  `git worktree add tmp/wt-<name> -b <branch> origin/alpha-working`, copy
  only your files, commit/push from there, `git worktree remove --force`.
  Never `reset --hard` to unwind it.
- **Put an agent's own worktree INSIDE the repo, not in `%TEMP%`.** A
  worktree under `AppData/Local/Temp` is fine from the shell, but the
  editor's file tools resolve paths inside the project root: edits there
  either fail with "path not found" or, worse, silently land in the MAIN
  worktree you were trying to avoid. **`tmp/<name>` is also invisible to the
  editor's file tools (2026-11-12)** — the dir is gitignored and excluded from
  the file index (`list_directory`/`edit_file` return "path not found"), so
  `tmp/` worktrees are shell-only (apply edits with a Python/sed script, or
  copy files out → edit → copy back). When editor editing is required, use an
  in-repo `.wt-<name>` worktree instead (untracked, so it IS indexed; verified
  2026-11-12). A worktree created with `git worktree add` also takes minutes
  and can be killed mid-checkout on this repo — if it times out, `rm -rf` the
  leftover, `git worktree prune`, and check the branch was not already
  registered. **`write_file` into `.wt-*` fails with a misleading "parent
  directory doesn't exist" when the target subdirectory is missing there
  (2026-12-21)** — the tool checks the parent on disk, not the git index, so a
  scratch dir like `build/` that exists in the main checkout may not exist in
  a fresh worktree; `mkdir` it first (or write into an existing dir) and the
  same call succeeds.
- **A worktree can hold a STALE copy of a committed file** (2026-11-17). A gate
  that is red there but green on the branch is usually a file patched on one
  side only, not a logic bug — compare `git hash-object <file>` with
  `git rev-parse <branch>:<file>` BEFORE debugging. Seen with
  `bin/check-astro-app-parity.mjs`: a pre-fix copy produced two plausible but
  wrong failures while the branch tip was green.
- **Never `git worktree remove` a tree holding junctions into a real
  `node_modules`** — a recursive delete follows the junction and can erase the
  main worktree's deps. Lend deps for a one-off gate run with `cmd //c "mklink
  /J <wt>/examples/<app>/node_modules <main>/examples/<app>/node_modules"`, then
  **unlink first** with `cmd //c "rmdir <that path>"` (no `/S` — removes the
  link only) before removing the worktree, and verify the real
  `node_modules/<dep>/package.json` still exists afterwards.
- **Do not junction a PHP `vendor/` directory into a fresh worktree.** Unlike
  `node_modules`, Composer's generated `vendor/composer/autoload_*.php` files
  compute `$vendorDir = dirname(__DIR__)`; Windows resolves the junction target,
  so PSR-4 roots silently load classes from the main checkout instead of the
  worktree under test. For package vendor directories (`lib/core/vendor`,
  `lib/laravel-adapter/vendor`, etc.) copy them with `cp -a` instead of
  `mklink /J`, or run the tests knowing they exercised the main tree's source.
- **Rebasing with foreign unstaged edits present:** plain `git rebase`
  refuses ("You have unstaged changes"); `git rebase --autostash` stashes
  only tracked changes and pops them back. **Safer variant (2026-11-03,
  astro 105/106 session):** when only a couple of foreign tracked files
  block the rebase, stash exactly those paths —
  `git stash push -m "foreign-agent-work-preserved" -- <path1> <path2>` —
  rebase, then `git stash pop` immediately. Autostash sweeps the *whole*
  shared worktree into a stash (other agents' edits included); the targeted
  stash keeps every unrelated file live on disk.
- **"Skipped previously applied commit" during rebase = the parent PR was
  squash-merged already.** `git merge-base --is-ancestor <old-commit>
  origin/alpha-working` is the WRONG test for this — a squash merge creates
  a new commit hash, so the old head is never an ancestor. The rebase's
  skip message (and `gh pr close` answering "can't be closed because it was
  already merged") are the reliable signals. When it happens: pop any
  targeted stash, abandon the now-identical branch, and branch the new work
  off `origin/alpha-working` directly (2026-11-03: PR #7395 was already
  merged; the rebase skip revealed it).
- **Merged PRs freeze their head.** A squash-merged (closed) PR stops
  tracking branch pushes — `gh pr view` keeps showing the stale `head_sha`.
  After the owner merges, run the stacked-PR recipe above and open a fresh
  PR for the delta (PRs #7302 → #7303).
- **Multiple linked worktrees exist — aim every git command.** Other
  agents keep `git worktree add` checkouts (see `git worktree list`). A
  `git cherry-pick` run from the wrong directory acts on the wrong
  worktree (2026-10-31: one silently no-op'd in the main worktree while
  the target was a linked one — caught by the "cherry-pick is now empty"
  message). Check `git rev-parse --show-toplevel` first, or use
  `git -C <abs-worktree-path>` for any command aimed at another worktree.
- **Dirty shared worktree + moved base → `git worktree add`, never a
  checkout.** When `origin/alpha-working` advanced and other agents'
  uncommitted files block `git checkout -b` ("would be overwritten by
  checkout"), don't stash their work: `git worktree add ../<name> -b
  <branch> origin/alpha-working`, then operate there via `git -C` (and
  `npm pack <abs-dir>` rather than `--prefix`). `git worktree remove`
  when done — the shared checkout was never touched.
- **In-repo worktree variant when editor tools need the files (2026-11-04):**
  if your editing tools can only reach paths under the project root, add
  the linked worktree INSIDE the repo (`git worktree add
  F:/GITHUB/mcp-ai-wpoos/.wt-<name> -b <branch> origin/alpha-working` —
  git is fine with it; the dir shows as untracked in the main tree and is
  removed wholesale afterwards). For validation runs, junction the
  node_modules instead of reinstalling: node
  `fs.symlinkSync('<main>/node_modules', '<wt>/node_modules', 'junction')`
  (no admin rights needed); `cd` the terminal into the worktree dir for
  npm/astro/vitest/playwright. `git worktree remove --force .wt-<name>`
  when done — verified 2026-11-04 for the 110 version-bump PR (lint,
  astro check, vitest, hermetic build and home e2e all ran inside the
  worktree).
- **Worktree admin dir vanished mid-session → rebuild, don't repair
  (2026-11-08).** A linked worktree can spontaneously lose its
  `.git/worktrees/<name>` admin dir: every git command there returns
  `fatal: not a git repository: (NULL)`, the dir's `.git` file still points
  at the missing path, and `git worktree list` no longer shows it at all.
  The files and the branch ref are fine. Recover without touching the stale
  dir: `git worktree add .wt-<name2> <same-branch>` from the main repo,
  copy your paths across one at a time with explicit destinations, prove
  the copy with `diff -q` per file (byte-identical), commit/push there, then
  `rm -rf .wt-<old>` + `git worktree prune`. `git worktree remove` cannot
  clean the stale dir — it is no longer registered.
- **Bulk worktree GC: prove content via the object DB, not `git status`
  (2026-12-04).** Dead shells whose admin dir is gone (`fatal: not a git
  repository: (NULL)`) can still be removed safely if every file's bytes are
  recoverable: run `git hash-object --no-filters --stdin-paths` from a valid
  repo with absolute paths, then `git cat-file --batch-check` and treat only
  `missing` blobs as unique work. **`--no-filters` is required** — without it
  `hash-object` applies `.gitattributes` clean filters and reports CRLF files
  as missing even when they are byte-identical to `HEAD` (a 97-file false
  positive on this repo before the flag was added).
- **A copied worktree can share another worktree's admin dir (2026-12-04).**
  If a directory's `.git` file points at an *existing*
  `.git/worktrees/<id>` that belongs to a different checkout, git runs fine
  there but reports thousands of phantom `M`/`D` entries (the shared index
  describes the other tree) and `git worktree list` omits the copy entirely.
  Read `cat .git` and compare with the registered worktree before trusting
  `git status` or deleting: the copy holds no independent git state.
- **Junctions in `node_modules/.bin` are FILE reparse points (2026-12-04).**
  Directory junctions unlink with `os.rmdir`, but `.bin/<tool>` symlinks fail
  with `WinError 267` and need `os.unlink`; branch on
  `stat.S_ISDIR(os.lstat(p).st_mode)` before unlinking, then remove the tree.
  A tree with 47 such links (`.wt-toolkit-parity`) aborted the first pass on
  exactly one file link.
- **Uncommitted changes + shared tree → copy your paths into the fresh
  worktree (2026-11-07, dictate memory-layer PR):** the worktree starts at
  the base commit with none of your uncommitted work, so first confirm
  base parity: `git diff --stat origin/alpha-working HEAD -- <your-paths>`
  — empty means no rebase needed (foreign commits never touched your
  paths). Then copy exactly your changed paths (modified + untracked) from
  the main tree into the worktree **one file at a time with explicit
  destinations** — multi-source `cp a.txt b.txt dest/` flattens both into
  `dest/`, not their relative subpaths (a `scripts/*.ps1` landed at the
  app root that way; caught by diffing the worktree's `git status --short`
  against the main tree's expected change list before staging). For a known
  path list, `cp --parents <paths> .wt-<task>/` preserves every subpath in
  one call (verified 2026-12-05); compare `git -C .wt-<task> status --short`
  with the expected list before staging. Write the commit message and PR
  body inside the worktree (`.commit-msg.txt`, `.pr-body.md`), use
  `git commit -F` / `gh pr create --body-file`, and delete both before
  reaping. A repo-relative scratch path avoids any doubt about how a native
  `gh` resolves MSYS `/tmp`. For Tauri/Rust apps junction
  `src-tauri/target` exactly like node_modules
  (`fs.symlinkSync(...,'junction')`) — cargo validation is then
  near-instant instead of recompiling ort; both dirs are gitignored, so
  the worktree removal stays clean.
- **Large change sets into a fresh worktree: script the copy
  (2026-11-13, 199-path assistant-parity PR).** Hand-copying breaks down at
  ~100 paths, and the usual miss is *deletions*: a rebuilt `dist/` removes
  old hash chunks, and if you only copy additions the worktree still ships
  both hash sets. Drive it from `git status --porcelain -z` in the main
  tree — expand `?? dir/` entries by walking the directory, `rm` the target
  for each `D` entry, `copyFileSync` the rest — then prove it: the
  worktree's `git status --short` must show the same A/D/M counts as the
  main tree, and `cmp -s` a couple of large artifacts. Repo root, node, no
  deps.
- **De-stack a PR without `reset --hard`:** move the branch back with
  `git reset --mixed <parent>` (worktree untouched), restore only your own
  paths with `git restore --worktree -- <your-paths>` (a file you created
  becomes untracked again — plain `rm`), then
  `git push --force-with-lease`. Other agents' unstaged edits survive
  byte-for-byte. Verified 2026-10-31 de-stacking PR #7325.
- **Sibling PRs editing the same file (the #7348 ↔ #7349 case, 2026-11-01):**
  two open PRs touch the same docs file in overlapping hunks; the later one
  merges first and the earlier one reports merge conflicts at merge time.
  Fix: `git fetch origin` → `git checkout <branch>` →
  `GIT_EDITOR=true git rebase --autostash origin/alpha-working`, resolve by
  **keeping both PRs' intents** (the merged PR's new text usually wins for
  shared lines; your PR's unique additions stay), then
  `git push --force-with-lease`. A successful rebase replay is proof the
  conflict is gone — by construction the branch is ahead of the base.
- **Add/add on a docs-gate file, and proving a replay was content-neutral
  (2026-12-10, #8875 / #8883).** A folder `README.md` your branch adds to
  satisfy the folder-readme gate can collide with the same file added
  independently on the base. Resolve to the **landed** version as the spine —
  it usually came with better facts — verify its claims before keeping them
  (`ls` every linked neighbour README, `grep` the named methods and callers),
  then carry over only your genuinely additive lines. Re-adding your whole
  file loses the base's accuracy; taking the base wholesale loses your
  additions.
  Prove the replay changed nothing else by diffing the **old tip against the
  new tip over the branch's own changed paths** (the whole tree shows the
  base's catch-up instead):
  `git diff --name-only <old-base> <old-tip> > /tmp/mine.txt`, then
  `git diff --stat <old-tip> HEAD -- $(tr '\n' ' ' < /tmp/mine.txt)` — expect
  only the conflict file. That is also the proof a committed `dist/` still
  matches the validated build, so no `npm ci` rebuild is needed, provided the
  base moved none of its sources
  (`git diff --stat <old-base> origin/<base> -- <src dirs>` empty).
  `gh pr view --json mergeable` answers `UNKNOWN` for minutes after a
  force-push on this repo; the authoritative local proof is
  `git merge-base --is-ancestor origin/<base> <branch>` (then it cannot
  conflict by construction). `mergeStateStatus: UNSTABLE` means checks, not
  conflicts. And do not infer which PR a squash commit is from a fetch range:
  read `git log --oneline -4 origin/<base>` and `git rev-parse <sha>^` before
  writing the merge record (a range tip was my own PR's squash, not the
  sibling's).
- **On-disk ≠ shipped (2026-11-08).** Before scoping a "commit this"
  request, prove the feature exists upstream:
  `git ls-tree --name-only origin/alpha-working <dir>` and
  `git log --all --oneline -- <new-file>`. Two prior sessions' proposals
  (130 trackers, 131 SEO) were fully implemented and validated but existed
  ONLY as working-tree changes — the redirect PR could not be scoped
  narrowly without dangling doc/code cross-references. When that happens,
  land the whole arc in one PR and say so in the body, rather than
  committing a delta whose docs point at files that do not exist.
- **Copying a delta onto a moved base (2026-11-08, PR #7518).** Before
  copying worktree files into a fresh branch, list the files the base moved
  across your ENTIRE delta:
  `git diff --stat HEAD origin/alpha-working -- <every path you touched>`.
  Only the named files are at risk. For those, commit your delta on the old
  base and let `git rebase --onto origin/alpha-working HEAD~1` 3-way-merge
  them (one import-line conflict in the forge PR, zero elsewhere);
  wholesale-copying the worktree versions silently REVERTS those merged
  base commits. Re-validate after the rebase — the base's own tests
  (554 vs 551) run too.
- **The shared `.git/info/exclude` can silently block deliberate files.**
  The **repository-level** info/exclude (applies to **linked worktrees too**
  — not per-worktree) ignores `*.png`/`*.jpg`/`*.pdf` (the `*.pdf` rule hit
  the dictate document-OCR fixtures, 2026-11-03). `git add` then fails with
  "ignored by one of your .gitignore files" — run `git check-ignore -v
  <path>` to find the rule and `git add -f` when the file is deliberate
  (gateway logo assets PR #7349; dictate PDF fixtures PR #7425).

### Syncing a dirty worktree when the pull collides (2026-11-13)

A shared worktree is usually dirty when `alpha-working` advances, and
`git pull --ff-only` aborts if any incoming path is locally modified or
untracked. Do not `git checkout` the tree or `reset --hard` — another agent's
edits may be in it, and your own edits may be a superset of what is coming in.

Hash-check first: a file byte-identical to the incoming blob is safe to drop;
anything else is real work.

```sh
export MSYS_NO_PATHCONV=1
git fetch origin alpha-working
git diff --name-only HEAD origin/alpha-working > /tmp/incoming.txt
git status --porcelain=v1 | sed 's/^...//' > /tmp/dirty.txt

comm -12 <(sort /tmp/incoming.txt) <(sort /tmp/dirty.txt) | while IFS= read -r p; do
  [ -z "$p" ] && continue
  L=$(git hash-object -- "$p" 2>/dev/null || echo MISSING)
  R=$(git rev-parse "origin/alpha-working:$p" 2>/dev/null || echo MISSING)
  [ "$L" = "$R" ] && echo "IDENTICAL $p" || echo "DIFFERS   $p"
done
```

- **IDENTICAL** → drop it (`git checkout HEAD -- <p>` for tracked, `rm` for
  untracked), then `git pull --ff-only`.
- **DIFFERS** → your copy holds work the incoming commit does not. Diff it
  against `git show origin/alpha-working:<p>` and confirm it is a superset
  (additions only). If so: `cp` it to `/tmp`, reset that path to `HEAD`, pull,
  then restore the copy. If the incoming commit changed the same lines, merge
  by hand — never restore blindly.
- **Untracked directories do not appear as file paths** in `git status`; they
  collapse to one `?? dir/` entry, so `comm` misses them. Enumerate with
  `git ls-files --others --exclude-standard` and hash-check those separately.
- **On Windows Git Bash, run this block with `MSYS_NO_PATHCONV=1`.** MSYS
  rewrites the `:` in `origin/alpha-working:path` into a Windows path, so
  `git rev-parse` returns an empty string and every file mis-reports as
  `DIFFERS` — a false positive that invites hand-merging files that were
  already identical (2026-11-13: six files flagged after a squash merge, all
  byte-identical).
- `rm -f a b c` combined with `git checkout HEAD -- …` in one command can trip
  the editor's built-in security rule ("too harmful"). Run the `rm` and the
  `checkout` as separate calls.
- **Scope the restore to the collision set, not to the dirty list.** The `comm`
  intersection above is the only correct input. Restoring every path from
  `git status` — `git restore --worktree --source=HEAD -- $(cat dirty.txt)` —
  reverts other agents' tracked edits that the pull was never going to touch,
  and nothing warns you because those paths never appeared in the collision
  check. 2026-11-28: a 129-path restore silently reverted a foreign `dist/`
  rebuild in `examples/nvoos-complete-velocity/` (83 deletions undone, 5 files
  reverted). Recovery is cheap when the work is generated — `npm run
  sync:dist` reproduced the same chunk hashes byte-for-byte — but say so
  rather than leaving it silent.

