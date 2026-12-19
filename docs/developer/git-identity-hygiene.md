# Commit Identity Hygiene

How this repository keeps placeholder git identities out of the history, why
it matters, and what to do when the check fires.

## Why this exists

Git records a commit's author as free text: a name and an email address. GitHub
then **links that email to an account**, and an account it links to is credited
as a contributor.

Two things make that dangerous:

1. **Placeholders are common.** An agent session, a fresh container, or a CI
   runner that never had `user.name` / `user.email` set will happily commit as
   `x <x@x>`, `user <user@example.com>`, or `root <root@localhost>`. The commit
   succeeds; nothing warns.
2. **Merge makes it permanent.** When a pull request is squash-merged, GitHub
   reads the `Co-authored-by:` trailers out of the branch commits and writes
   them into the single commit it creates on the default branch. A placeholder
   address that matches a real (often dormant, often unrelated) account
   therefore lands on the default branch as a co-author — and it appears in the
   repository's contributor list.

Removing that credit afterwards means rewriting the default branch, which
invalidates every clone, every open pull request, and every signed commit. It
is not worth doing, so the check runs **before** the trailer can reach `main`.

Upstream guidance on the trailer format: GitHub's
[Creating a commit with multiple authors](https://docs.github.com/en/pull-requests/committing-changes-to-your-project/creating-and-editing-commits/creating-a-commit-with-multiple-authors)
— the email must be associated with the co-author's GitHub account (or be their
GitHub `noreply` address) for the attribution to count.

## What is rejected

The check inspects **three identities per commit** — the author, the committer,
and every `Co-authored-by:` trailer — and rejects:

| Rule | Example that fails |
| --- | --- |
| Email has no `@` | `devnvdigitalsolutions.com` |
| Empty local part | `@nvdigitalsolutions.com` |
| Domain has no dot | `x@x` |
| Top-level domain under two letters | `a@b.c` |
| Top-level domain is not letters | `user@host.12` |
| Reserved / special-use domain | `user@example.com`, `root@localhost`, `bot@ci.test`, `user@box.localdomain`, `x@thing.example` |
| Empty name | ` <someone@nvdigitalsolutions.com>` |
| One-character name | `x <x@x>` |

Reserved domains follow RFC 2606, RFC 6761 and RFC 6762: `example.com`,
`example.net`, `example.org`, `example`, `localhost`, `invalid`, `test`, and the
`.test`, `.invalid`, `.localhost`, `.localdomain`, `.example`,
`.example.com`, `.example.net`, `.example.org` suffixes.

These all pass, and must: maintainer and company addresses, GitHub `noreply`
addresses (`123456+user@users.noreply.github.com`), app and bot identities
(`github-actions[bot]`, `dependabot[bot]`), and agent vendors that use real
domains (`noreply@anthropic.com`, `cursoragent@cursor.com`).

## Where it is enforced

| Surface | Scope | Blocking |
| --- | --- | --- |
| `.githooks/commit-msg` | the commit you are about to make | yes, once installed |
| `.github/workflows/commit-identity.yml` | every commit in the pull request | yes |
| `composer run quality:commit-identity` | `HEAD` on demand | manual |
| `bin/check-commit-identity.sh --all` | the whole history | manual audit |

All four call the same script, so the rules cannot drift.

The CI job does not walk a commit range. This repository's pack is ~40 GiB, so
`actions/checkout` with `fetch-depth: 0` stalls and the run has to be cancelled.
The workflow reads the pull request's commit SHAs from the REST API and validates
exactly those with `--shas`, which needs no ancestry and cannot accidentally
include already-merged history.

### Enabling the local hook

Git only reads hooks from `.git/hooks`, which is not versioned. Point it at the
tracked directory once per clone:

```bash
bash bin/install-git-hooks.sh
```

This sets `core.hooksPath=.githooks` for that clone only. It is idempotent, and
it refuses to overwrite a different existing `core.hooksPath` unless you pass
`--force`.

The hook blocks a commit whose identity is unacceptable. If the checker itself
cannot run (exit 2), the hook **warns and allows** the commit — a broken hook
must never stop the team from working — and CI remains the authoritative gate.

## Fixing your machine

```bash
git config user.name  "Your Name"
git config user.email "you@your-domain.com"
```

Use the address associated with your GitHub account if you want commits to
count toward your profile. If you keep your email private, use the GitHub
`noreply` address from **Settings → Emails**:

```text
123456+your-username@users.noreply.github.com
```

Check what this clone would record right now:

```bash
git var GIT_AUTHOR_IDENT
```

`git var` reflects `GIT_AUTHOR_*` / `GIT_COMMITTER_*` environment overrides, so
it shows the identity that will actually be written — not just the config
default.

## Fixing commits that already carry a placeholder

Last commit only:

```bash
git commit --amend --reset-author --no-edit
```

A whole branch, once the config above is right:

```bash
git rebase -i --root --exec 'git commit --amend --reset-author --no-edit'
```

Then update the pull request:

```bash
git push --force-with-lease
```

`--force-with-lease` rather than `--force`: it refuses the push if someone else
pushed in the meantime.

## Fixing a bad `Co-authored-by` trailer

Edit the message of the commit that carries it:

```bash
git rebase -i <base>          # mark the commit "reword"
```

or non-interactively, for the last commit:

```bash
git commit --amend
```

Correct form — one line per co-author, at the end of the message, after a blank
line, using an address linked to that person's GitHub account:

```text
Add scoped database access toolkit

Co-authored-by: Jane Doe <123456+jane@users.noreply.github.com>
```

Do not add the trailer for tooling. If an agent helped, credit it only if it has
a real account and a real address; otherwise leave the trailer out entirely.

## The allowlist

`.githooks/identity-allowlist.txt` accepts addresses the structural rules would
otherwise reject. One address per line, case-insensitive, `#` comments. Entries
are accepted as-is.

Use it only when an address is genuinely correct and the rules cannot express
why. **Never** use it for placeholders: the whole point is that `x@x` and its
relatives must not reach the default branch.

## Running the check yourself

```bash
# The fixture table: no repository state required.
bash bin/check-commit-identity.sh --selftest

# The working tree's HEAD.
composer run quality:commit-identity

# A pull-request range.
bash bin/check-commit-identity.sh --range origin/alpha-working..HEAD

# Exactly the revisions listed in a file, one per line (what CI runs).
git rev-list origin/alpha-working..HEAD > /tmp/shas.txt
bash bin/check-commit-identity.sh --shas /tmp/shas.txt

# The whole history (audit; slower, one pass over every commit).
bash bin/check-commit-identity.sh --all
```

Exit codes: `0` clean, `1` identity problems, `2` usage or internal error.

## Known historical exception

Commit `996da7d3` (*Add scoped database access toolkit*, PR #8431) carries
`Co-authored-by: x <x@x>` on `main`. It predates this gate and is the only such
commit in the repository's history — `--all` reports exactly that one finding.

It is intentionally left in place. Rewriting `main` to remove a trailer would
invalidate every clone and open pull request for a cosmetic gain, and the
commit content itself is a reviewed feature change authored and committed by
`NV Digital Solutions`. The gate exists to stop the next one.

The same commit is mirrored into `nvoos-core` as `3865f9f028`, because
`sync-nvoos-core.yml` force-pushes a `git subtree split` of `lib/core` and the
split carries commit messages verbatim. The placeholder therefore appears as a
co-author on that mirror too. Fixing `nvoos-core` on its own achieves nothing:
the next `lib/core/**` push re-splits the monorepo history and restores the same
commit, so `main` is the only place it could be removed.

Instead of rewriting `main`, `sync-nvoos-core.yml` strips placeholder trailers
from the split before the force-push, and fails the job when a placeholder is
found but the rewritten ref is unchanged. The mirror history was rewritten on
2026-11-30 — the mirrored commit is now `406fc1c23a` — and carries no placeholder
co-author.
