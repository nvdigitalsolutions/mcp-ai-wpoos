# Merging when the merge API fails, and rebasing a sparse worktree

Two mechanics that cost real time on 2026-12-10. Both are about finishing a PR
that is already green, not about the code in it.

## The merge API answers 500

Symptom: `gh pr merge` prints `GraphQL: Something went wrong while executing
your query`, and `PUT /repos/<o>/<r>/pulls/<n>/merge` answers **HTTP 500 with
an empty body** (`gh api` reports `unexpected end of JSON input`). Meanwhile:

- `GET /pulls/<n>` reports `mergeable: true`, `mergeable_state: unstable`,
- `githubstatus.com` says "All Systems Operational",
- squash, merge **and** GraphQL all fail together,
- `GET /repos/<o>/<r>/branches/<base>/protection` answers 404 (`Branch not
  protected`), so nothing is waiting on a required check.

That combination means the merge service is failing for this PR. Ruled out by
testing, not by theory: shortening the PR body (long markdown, `§`, em-dashes)
changed nothing, and so did waiting out a rate limit (`rate_limit` showed 4,990
remaining).

### Fallback: merge locally and push

An unprotected base accepts the push, and the PR is then marked **merged**,
because its head commits become reachable from the base:

```sh
# Save the body first — diagnosis sometimes involves shortening it.
gh api repos/<o>/<r>/pulls/<n> --jq .body > /tmp/pr<n>-body.md

git fetch origin alpha-working
git switch -c merge/pr-<n> origin/alpha-working
GIT_EDITOR=true git merge --no-ff <head-branch> \
  -m "Merge pull request #<n> from <owner>/<head-branch>"
git push origin HEAD:alpha-working
git switch <head-branch> && git branch -D merge/pr-<n>
```

Verify with `gh api repos/<o>/<r>/pulls/<n> --jq '{state,merged,merged_at}'` —
it flips to `merged: true` within seconds of the push.

Report two consequences rather than hiding them:

1. The history gets a **merge commit** where this repo normally squashes PRs.
2. Any PR description shortened while diagnosing must be restored:
   `gh api -X PATCH repos/<o>/<r>/pulls/<n> -F body=@/tmp/pr<n>-body.md`.

If the base *is* protected, this fallback is not available; wait and retry the
API, and re-check `githubstatus.com/api/v2/incidents/unresolved.json` for an
incident the status summary has not absorbed yet.

## Rebasing a `--no-checkout` worktree

A worktree created with `git worktree add --no-checkout` (then `git checkout
HEAD -- <a few paths>`) has an index that still describes the full tree while
the working tree holds only those paths. Everything else reads as a deletion.

`git rebase origin/<base>` refuses before it starts:

```
error: cannot rebase: You have unstaged changes.
error: Please commit or stash them.
```

`git status` lists thousands of `D` entries that are not yours. Confirm the
diff really is deletion-only — `git diff --stat | tail -1` should read
`N files changed, 0 insertions(+)` (anything else means an uncommitted edit,
so stop and stash it) — then restore:

```sh
git checkout HEAD -- .
git --no-optional-locks status --short   # must be empty
GIT_EDITOR=true git rebase origin/alpha-working
```

Restoring is cheap and safe *because* nothing of yours is uncommitted, and it
is the only way back to a tree the suite and `phpcbf` can run against. After
the rebase, keep the full tree: a sparse worktree only pays off for
lockfile-only work.

## Conflict rule: when upstream fixed the same bug

A rebase onto a branch that has independently fixed the bug you fixed will
conflict in exactly that hunk. Read both sides before resolving, and keep
upstream's if it is the stronger variant — your commit then becomes a no-op
for that file, which is the correct outcome and shrinks the PR's surface. Do
not "restore" your version because it is the one you tested:

- 2026-12-10, `class-wp-mcp-ai-crm-campaign-store.php`: upstream validated a
  cached campaign post id with `wp_cache_delete()` before `get_post()`, which
  also survives a persistent object cache; the local branch only re-read
  `get_post()`. Keeping upstream left the commit carrying just the attribution
  half of its fix.
