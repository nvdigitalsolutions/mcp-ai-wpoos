## Rewriting commit messages and the nvoos-core mirror (2026-11-30, commit-identity PRs)

A placeholder git identity (`x <x@x>`) credits an **unrelated GitHub account**,
because GitHub maps a commit's author email to an account. The repo now gates it:
`bin/check-commit-identity.sh` (author, committer, every `Co-authored-by`),
`.githooks/commit-msg` (opt-in via `bin/install-git-hooks.sh`), the PR-only
`Commit Identity` workflow, and `composer run quality:commit-identity`. Background:
`docs/developer/git-identity-hygiene.md`. Never add a trailer for tooling that has
no real account.

- **`filter-branch --msg-filter` receives the RAW message, which may not end in a
  newline.** `git log --format=%B` appends one, so a filter tested through `%B`
  passes while `filter-branch` matches nothing: the run logs
  `WARNING: Ref '<ref>' is unchanged`, the push says `Everything up-to-date`, and
  the job still goes green (2026-11-30: the mirror kept the credit through a
  "successful" sync). Feed the filter what filter-branch feeds it --
  `git cat-file commit <sha> | sed '1,/^$/d' | perl -0p filter.pl` -- and make the
  line terminator optional (`\n?`), never required.
- **A message-only rewrite keeps unaffected SHAs.** Git is content-addressed, so
  ancestors of the edited commit keep their IDs and only that commit plus its
  descendants change. That makes the guard cheap: capture `git rev-parse <ref>`
  before and after, and fail when placeholders were found but the ref did not
  move. A gate that silently no-ops is worse than no gate.
- **`grep -q` under `pipefail` is a false negative.** The early exit SIGPIPEs the
  producer (`git log`), the pipeline reports failure, and `if ! ... | grep -q`
  reads as "nothing found". Use `grep -c` and test the count.
- **The nvoos-core mirror is derived.** `sync-nvoos-core.yml` force-pushes a
  `git subtree split` of `lib/core`, so its SHAs differ from the monorepo and its
  tags share no ancestry with `main`. Editing the mirror alone is futile -- the
  next `lib/core/**` push re-splits and restores it -- so strip at the boundary,
  before the push. Verify a mirror rewrite with
  `gh api "repos/<o>/<r>/compare/<old>...main" --jq .status` (`diverged`) plus a
  scan for the bad string across all messages.
- **Test a workflow change without merging it:** `gh workflow run <file>.yml
  --ref <branch>` works for a registered workflow on a non-default branch. Budget
  the run: this sync's `fetch-depth: 0` checkout on a ~40 GiB pack took 13-17 min,
  with `git subtree split` adding ~90 s.
- **`export-ignore` is an archive rule, not an attribute rule.** `git check-attr
  export-ignore <path>` reports `unspecified` for files inside a directory listed
  as `dir/`, yet `git archive` excludes the whole subtree. Verify with
  `git archive --format=tar HEAD | tar -t | grep -c '^dir/'` (0 = excluded). Use
  `dir/` to drop the directory entry itself, `dir/**` to keep an empty entry.

## A shallow worktree reports enormous pushes (2026-12-03)

`git push` from a shallow `wt-*` checkout can print
`Writing objects: 100% (900/900), 209.41 MiB` for a one-line commit. The clone
is shallow (`git rev-parse --is-shallow-repository`), so negotiation sends
objects the remote may already have; it is bandwidth noise, not content.

Prove the real footprint with the range, not the push summary:

```bash
git rev-list --objects <base>..HEAD | wc -l
git rev-list --objects <base>..HEAD \
  | git cat-file --batch-check='%(objecttype) %(objectsize) %(rest)' \
  | sort -k2 -nr | head -5
```

A handful of objects means the push is fine — GitHub dedupes by SHA. Do not
deepen the clone mid-task to "fix" it.

## Release tag, artifact build and binary conflicts (2026-12-14, 1.2.35)

- **A `build:` commit landing on the base after you rebase turns the whole
  `build/` set into binary conflicts.** Those are generated files — never
  hand-resolve them. Rebase and prefer upstream for the conflicting hunks:
  during `git rebase`, `-X ours` means the commit you are rebasing **onto**
  (the opposite of merge). `git rebase -X ours origin/alpha-working` keeps the
  base's rebuilt artifacts and applies your non-artifact commits cleanly.
- **The PR's own CI build commit is worth keeping.** A `Build Plugin` run
  auto-commits `build/…-<version>.zip` to the PR head. Reset to the remote
  branch and rebase *that* history rather than force-pushing your local commits
  over it, or the release ZIP disappears.
- **The release ZIP is often already on trunk.** Once the catch-up PR carrying
  the CI build commit merges, `build/nvdigital-open-operator-system-oos-complete-<v>.zip`
  is in `alpha-working`. `gh run download` can stall on a 50 MB artifact from a
  Windows client; fetching
  `https://raw.githubusercontent.com/<repo>/alpha-working/build/<zip>` on the
  target host is faster and needs no token when the repo is public.
- **A tag push may not fire the release workflow.** `build-nvdigital-oos-wporg.yml`
  declares `on.push.tags`, yet every historical run in this repo is
  `workflow_dispatch`. Do not wait on it:
  `gh workflow run build-nvdigital-oos-wporg.yml --ref <tag> -f version=<v> -f create_release=true`
  — dispatching on the **tag ref** builds the exact release tree; dispatching on
  `alpha-working` builds whatever has merged since.

## Release 403: token lacks workflows permission (2026-12-14)

- **`Create release` → 403 `Resource not accessible by integration` is a
  workflow-scope rejection, not a missing `contents: write`.** GitHub requires
  the token creating/updating a release to be authorized to modify workflows
  whenever the commit identified by `target_commitish` (or, when omitted, the
  default branch's latest commit) changes anything under `.github/workflows/`
  relative to the default branch (`main`). Release commits on `alpha-working`
  differ from `main` most days, and `GITHUB_TOKEN` can never hold `workflows`
  (`permissions: workflows` is invalid). Runs #251–#254 of
  `build-nvdigital-oos-wporg.yml` failed this way; the action's "your token/PAT
  does not have the required permission" line is misleading — read the job's
  `GITHUB_TOKEN Permissions` block first (it showed `Contents: write`).
- **Omit `target_commitish` when the tag already exists.** The API ignores it
  for an existing tag; omitting it resolves the default-branch commit for the
  check, so `GITHUB_TOKEN` is accepted and the release attaches to the existing
  tag. Only send `target_commitish: github.sha` when the tag must be created,
  and use `secrets.OOS_RELEASE_TOKEN || secrets.GITHUB_TOKEN` (fine-grained PAT
  scoped to this repo: Contents read/write + Workflows read/write). Probe + full
  recipe:
  [`reference/release-create-403-workflow-scope.md`](reference/release-create-403-workflow-scope.md).

## gh CLI gotchas

- **`git archive` strips `package.json` and `bin/` repo-wide** — the root
  `.gitattributes` export-ignores them (meant for the plugin's release
  zips). Never `git archive <rev> packages/<pkg>` to extract package
  content (silently incomplete tar) — copy from a worktree checkout
  instead.
- `gh workflow run <name> --ref <branch>` resolves and dispatches against
  `<branch>` even when the workflow file is NOT on the default branch
  (verified 2026-11-02 — dispatched a branch-only sync workflow this way).
  The 404-on-default-branch behaviour still applies to the no-`--ref` form;
  the API filename form (`POST /actions/workflows/<file>/dispatches` with
  `ref=<branch>`) remains the fallback.
  **Contradicted 2026-12-14 (gh 2.92.0):** a probe workflow that existed only on
  a feature branch answered `HTTP 404: workflow <file> not found on the default
  branch` — by filename it must exist on the default branch. To run a
  branch-only probe, give it `on: push: branches: [<throwaway-branch>]`, push
  that branch, then delete it.
- `gh pr checks <n>` shows queued runs; the repo-wide **PHP Linting workflow
  takes ~20–30 minutes** — don't retry or "fix" it while it's simply running.
  `Forbidden pattern checks` alone took 27m once, and
  `PHP Compatibility Check` + `WPCS 3.0` can sit `pending` indefinitely
  (verified 2026-11-08 on an already-merged PR).
- **"They are not a gate" was the wrong conclusion (corrected 2026-11-16).**
  The `WPCS 3.0` job wedges on `Get changed PHP files`
  (`tj-actions/changed-files`), so **every later step stays `pending`** —
  including the PSR-12 gate for `docker/laravel/**`. Six style errors merged
  into `alpha-working` that way (#7862–#7864), because a `pending` check does
  not fail a PR. #7865 moves both ruleset checks above the wedging step.
  A `pending` check is not evidence of a pass: confirm the **steps**, not the
  label, before calling a PR verified.

  ```sh
  gh api repos/<org>/<repo>/actions/jobs/<job-id> \
    --jq '.steps[] | {n:.number, name, status, conclusion}'
  ```

  Read `.conclusion`, not `.status` — a wedged step and a queued one both say
  `in_progress`/`pending`. Report `mergeable` (`MERGEABLE`) plus the JS suites
  (`test`, `test (18.x)`, `test (20.x)`) when the linting workflow is still
  running, but say that the lint gate has not reported.
- **`gh run view --job <id> --log-failed` refuses while the parent run is
  live** ("run … is still in progress; logs will be available when it is
  complete") — which is exactly when you want a fast failure. Pull the job log
  directly instead:
  `gh api repos/<o>/<r>/actions/jobs/<id>/logs | grep -E '✘|FAILED|Tests:'`.
  It streams the same text for a finished job and works while the run is
  still going, so a live workflow is not a reason to stop triaging.
- **The wedge is bounded in `php-compatibility` too (2026-11-21).** #8041 added
  `timeout-minutes: 5` + `continue-on-error: true` to the compatibility job's
  `Get changed PHP files` step, matching what `wpcs` already carried. Proven on
  #8041's own run, where the action wedged again: the step ended at **exactly
  5m 00s** (`20:06:12Z → 20:11:12Z`), both compat steps reported
  `completed/skipped`, and the job concluded **success**. On a branch that
  contains #8041 a wedge costs five minutes and a skip, not six hours of
  pending — so **do not cancel-and-retry**; the action wedges again.
  `continue-on-error` rewrites the step's *outcome*, so its `conclusion` reads
  `success` even when the timeout fired — prove it with the step's
  `started_at`/`completed_at` delta, not the label.
  `Forbidden pattern checks` is a different failure: it can stall in
  `Checkout repository` (15+ min observed 2026-11-21), which no changed-files
  timeout covers.
- `gh api` / `gh pr comment` intermittently fail here with
  `net/http: TLS handshake timeout` (2026-11-16, several in a row). Retry —
  it is the network, not the token or a missing permission.
- **`gh run view <id> --json status,conclusion` can return EMPTY while a run
  is queued** (2026-11-22, forge-bridge #8108: twelve polls printed blank
  lines). The job-level query stayed reliable and is the one to poll when you
  only need "did my jobs pass":
  `gh run view <id> --json jobs --jq '.jobs[] | [.name,.status,(.conclusion//"-")] | @tsv'`.
  A blank poll is not a failure — do not cancel and retry the workflow.
- **A merged PR cancels its in-flight checks; `gh pr checks` renders that as
  `fail` (2026-12-03).** `gh run view <id>` shows "The run was canceled by
  @…". Read the annotation before chasing a code failure: the code was never
  tested, and the merge already happened.
- **`gh pr view --json headRefOid` can lag a just-pushed commit
  (2026-12-03).** The PR page reported the previous head for a minute after a
  successful push. Confirm the remote tip with
  `git ls-remote origin refs/heads/<branch>` before concluding the push failed.
- **Backticks inside `--body "…"` are shell command substitution (2026-12-10).**
  A PR body written that way lost every inline-code span: the rendered body read
  `The live product (, 49487)` and `the  description/usage/ schema`, because bash
  executed the backticked text. The `bash: … command not found` lines are easy to
  miss among the tool output, and the PR is still created — just wrong. Write the
  body to a file and pass `--body-file <path>`, then confirm with
  `gh pr view <n> --json body --jq .body`; repair with
  `gh pr edit <n> --body-file <path>`. (Bodies created in the same session with
  different content were unaffected, so check every one rather than assuming.)
- After a forced push, GitHub recomputes conflict status automatically;
  re-check `mergeable` before reporting done.
