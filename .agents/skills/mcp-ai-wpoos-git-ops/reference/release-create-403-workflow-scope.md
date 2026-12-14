# Release creation 403 when the target commit's workflows differ from `main`

Verified 2026-12-14 on `build-nvdigital-oos-wporg.yml` runs #251-#254
(`nvdigital-oos-v1.2.35` / `v1.2.36`), fixed in PR #9001.

## Symptom

`softprops/action-gh-release` fails in **Create release**:

```
👩‍🏭 Creating new GitHub release for tag nvdigital-oos-v1.2.36 using commit "9db0ef3..."
⚠️ GitHub release failed with status: 403
{"message":"Resource not accessible by integration",
 "documentation_url":"https://docs.github.com/rest/releases/releases#create-a-release","status":"403"}
⚠️ Unexpected error fetching GitHub release for tag refs/heads/alpha-working: ...
```

The action's "your GitHub token/PAT does not have the required permission" line
is misleading. Check the job's **GITHUB_TOKEN Permissions** block in `Set up job`
first: it already read `Contents: write` / `Metadata: read`.

## Root cause

GitHub's create-release / update-release endpoints require the authenticating
token to be **authorized to modify workflows** whenever the commit identified by
`target_commitish` (or, when `target_commitish` is omitted, the latest commit on
the default branch) adds or modifies any file under `.github/workflows/`
relative to the repository's default branch. Without it the API returns 403
`Resource not accessible by integration` (the docs note says 404 on some
authentication paths).

`GITHUB_TOKEN` can never satisfy this: `workflows` is not a valid `permissions:`
key for Actions tokens. A classic PAT needs the `workflow` scope; a fine-grained
PAT or GitHub App installation token needs the **Workflows: Read and write**
repository permission (plus Contents: Read and write).

This repo's default branch is `main`; releases are cut from `alpha-working`,
whose `.github/workflows/` differs from `main` most days. Passing
`target_commitish: ${{ github.sha }}` points the check at that release commit,
so the API rejects the request before any draft release is created.

## Fix pattern (PR #9001)

1. **When the release tag already exists, do not send `target_commitish`.**
   The API ignores it for an existing tag (`Unused if the Git tag already
   exists`). With it omitted, the check resolves the default branch's latest
   commit, whose workflows match `main`, so `GITHUB_TOKEN` is accepted and the
   release attaches to the existing tag (the correct commit).
2. **Only send `target_commitish` when the tag must be created**, and pass a
   token that can write workflows:
   `token: ${{ secrets.OOS_RELEASE_TOKEN || secrets.GITHUB_TOKEN }}`.
   `OOS_RELEASE_TOKEN` is a fine-grained PAT scoped to this repo with
   `Contents: Read and write` + `Workflows: Read and write`. When the tag is
   missing and the secret is unset, emit a `::warning` in the preflight step.
3. `softprops/action-gh-release@v2` creates non-prerelease releases as drafts
   first (`draft: true`), uploads assets, then publishes via
   `finalizeRelease`, which sends no `target_commitish` — so omitting it on
   create is enough.

Workflow shape (`build-nvdigital-oos-wporg.yml` → **Resolve release target**):

```yaml
- name: Resolve release target
  id: release_target
  env:
    RELEASE_TOKEN: ${{ secrets.OOS_RELEASE_TOKEN }}
    VERSION: ${{ steps.version.outputs.version }}
  run: |
    TAG="nvdigital-oos-v${VERSION}"
    if git ls-remote --exit-code --tags origin "refs/tags/${TAG}" >/dev/null 2>&1; then
      echo "target_commitish=" >> "$GITHUB_OUTPUT"
    else
      echo "target_commitish=${GITHUB_SHA}" >> "$GITHUB_OUTPUT"
    fi
...
with:
  target_commitish: ${{ steps.release_target.outputs.target_commitish }}
  token: ${{ secrets.OOS_RELEASE_TOKEN || secrets.GITHUB_TOKEN }}
```

An empty `target_commitish` input reaches the action as
`INPUT_TARGET_COMMITISH=""`; its `parseConfig` maps that to `undefined`, and
octokit omits the field from the request.

## Probe that proved it

A throwaway push-triggered workflow (branch deleted afterwards) with
`permissions: contents: write` and `GH_TOKEN: ${{ secrets.GITHUB_TOKEN }}`
called `POST /repos/.../releases` with `tag_name=nvdigital-oos-v1.2.36`,
`draft=true`, **no** `target_commitish` → **201** (response reports
`target_commitish: "main"`; the release still attaches to the existing tag),
then deleted the draft. The same call with `target_commitish` reproduces the
403.

## Exposure in other workflows

Every `softprops/action-gh-release` step authenticated with
`secrets.GITHUB_TOKEN` is subject to the same rule whenever its release commit's
workflows differ from `main`: `release.yml`, `publish-nvoos-dictate.yml`,
`build-spa-addons.yml`, `release-spa-addons.yml`, `build-canvas-addon.yml`,
`build-comic-reader-addon.yml`, `build-nvoos-checkout-api.yml`,
`build-nvoos-content-graph*.yml`. Apply the same omit-when-tag-exists /
workflow-capable-token pattern if they start failing 403 at Create release.
