# SVN release runbook — assets + trunk + tag (the upload step)

The procedure used to ship the five wp.org plugins (Proposal 232: commerce + MCP
parity, 2026-12-25), with the traps that cost time that day. It is the "now
upload it" half of the playbook: `SKILL.md` covers *readiness*; this covers the
push.

## 0. What the directory reads (reminder)

- `trunk/` + `tags/<v>/` hold the plugin code; `assets/` holds listing art
  (icons, banners, screenshots, `blueprints/blueprint.json`).
- The live plugin page reads the readme in the **stable tag** (the tag named by
  `Stable tag:`), not `trunk`.
- The plugin-info API (`https://api.wordpress.org/plugins/info/1.0/<slug>.json`)
  reports `version` and `last_updated` within minutes of the import; the
  `screenshots` count and `src=...?rev=<svn rev>` follow the assets commit.

## 1. Credentials (never in the repo)

- Cached SVN auth: SlikSvn reads `%APPDATA%\Subversion\auth\svn.simple\*`
  (one file per realm; `svn:realmstring` =
  `<https://plugins.svn.wordpress.org:443> Use your WordPress.org login`,
  `username = <wp.org user>`). The auth cache is enough to commit — don't ask
  for the password.
- CI uses GitHub secrets `SVN_USERNAME` / `SVN_PASSWORD` (only `release.yml`
  consumes them; the standalone plugins' workflows do **not** deploy to SVN).
- Verify you can reach the repo read-only first:
  `svn info https://plugins.svn.wordpress.org/<slug>/` and
  `svn ls https://plugins.svn.wordpress.org/<slug>/assets/`.

## 2. Assets (icons, banners, screenshots, blueprints)

1. Stage the changed assets: `.wordpress-org/assets/*` → `assets/`
   (PNG files are gitignored locally — `git add -f` when committing source).
2. Checkout once if needed: `svn co --depth=immediates <svn-url> <dir>` then
   `svn up --set-depth=infinity <dir>/assets` (a plain `svn up` on an
   immediates checkout leaves `assets/` empty).
3. Copy the new files in, `svn add <file>` (shows `A (bin)`), `svn status`,
   `svn ci -m "Update plugin listing assets: add screenshot-N (<what>)"`.
4. Verify: `svn ls <svn-url>/assets/ | grep screenshot-N` and
   `https://ps.w.org/<slug>/assets/screenshot-N.png` returns 200.
5. Screenshot captions live in `readme.txt` `== Screenshots ==` and pair by
   ordinal — add the caption line for a new screenshot in the same release
   (in both trunk and the tag).

## 3. Code — trunk + tag

Do all five plugins with the same shape (it is mechanical; only the ZIP path
and version differ):

```sh
# 1. Build the release ZIP from the merged tree (alpha-working), then verify:
unzip -l build/<slug>-v<ver>.zip | awk 'NR>3 {print $4}' | awk -F/ '{print $1}' | sort -u
unzip -p build/<slug>-v<ver>.zip <slug>/<slug>.php | grep -m1 'Version:'
unzip -p build/<slug>-v<ver>.zip <slug>/readme.txt | grep -m1 'Stable tag:'

# 2. Expand the working copy (immediates checkout must be deepened):
svn up --set-depth=infinity /path/to/svn/<slug>/trunk

# 3. Replace trunk with the ZIP root folder's contents (rsync --delete), then
#    let svn see additions:
#    via WSL: paths in Git Bash /tmp are /mnt/c/Users/<u>/AppData/Local/Temp/...
unzip -q build/<slug>-v<ver>.zip -d /tmp/extract
rsync -a --delete /tmp/extract/<slug>/ <svn-trunk>/
svn add --force <svn-trunk>
svn status <svn-trunk>          # expect only A / M — no ? or !
svn ci -m "<Plugin> <ver>: <what changed>"
svn cp -m "Tag <ver>" <svn-url>/trunk <svn-url>/tags/<ver>
```

Verify both copies:

```sh
svn cat <svn-url>/trunk/readme.txt          | grep -m1 'Stable tag'
svn cat <svn-url>/tags/<ver>/readme.txt     | grep -m1 'Stable tag'
svn ls  <svn-url>/trunk/includes/mcp/        # new classes landed
```

## 4. Traps seen on 2026-12-25 (all five plugins)

- **`svn ci` does not delete a missing file.** After `rsync --delete` removed a
  file that was versioned (design-system's dev `README.md`), `svn status`
  showed `!` but committing left the file in the repo unchanged. Run
  `svn rm <path>` explicitly and commit. The tag copied *before* the deletion
  then still contained it — `svn rm -m "…" <svn-url>/tags/<ver>/<path>`
  removes it from the tag (or create the tag only after the trunk cleanup).
- **`svn rm --force ./*` is blocked** by the local safety gate. Use
  `rsync --delete` from a fresh extract + `svn add --force`; no need to bulk
  delete.
- **Git Bash `/tmp` ≠ WSL `/tmp`.** Git Bash's `/tmp` is
  `C:\Users\<u>\AppData\Local\Temp` → WSL `/mnt/c/Users/<u>/AppData/Local/Temp`.
  `rsync` in Git Bash may be missing a DLL (`msys-xxhash-0.dll`) — run the
  rsync/zip steps inside `wsl bash -c "export PATH=/usr/bin:/bin:/usr/local/bin; …"`.
- **A `?` dir in `svn status`** means the whole stage/tree is new (e.g.
  `includes/mcp`); `svn add --force trunk` stages it recursively.
- **The ZIP builder is the source of truth for the ZIP shape**, not the
  working tree. Check the ZIP's top-level entries before uploading: the
  design-system builder did not honour `.distignore` until 2026-12-25
  (shipped `.wordpress-org/` + `WPORG-REVIEW-COMMERCE-NOTES.md`); a clean
  ZIP is `assets/ includes/ languages/ <slug>.php readme.txt uninstall.php`.
- **No workflows deploy these five to SVN** — only `release.yml` (main plugin)
  uses the `SVN_USERNAME`/`SVN_PASSWORD` secrets. The trunk/tag push here is a
  manual step.
- **The build-assets workflow can fail before the ZIPs are committed** (see
  `mcp-ai-wpoos-git-ops`, `build-assets.yml` rebase-conflict fix) — check
  `build/<slug>-v<ver>.zip` exists on `alpha-working` before uploading.

## 5. After the upload

- `curl https://api.wordpress.org/plugins/info/1.0/<slug>.json | jq '.version'`
  and `.screenshots | length` — confirm the new version and screenshot count.
- Plugin page returns 200 and references `<screenshot>.png?rev=<svn rev>`.
- `https://downloads.wordpress.org/plugin/<slug>.<ver>.zip` returns 200.
- Assets-only commits are queued (≈15 min grace for the blueprint); an
  assets-only commit does not change visibility — the trunk commit does.
