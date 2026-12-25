# NV oOS Forge Bridge — wp.org listing assets

This directory maps to the plugin's SVN `assets/` directory on
plugins.svn.wordpress.org. It never ships inside the plugin ZIP
(excluded via `.distignore` and the `plugin-check` CI job's staging list).

## Asset checklist

| File | Status | Notes |
|---|---|---|
| `assets/icon-128x128.png` | ✅ generated (2026-11-02) | Gemini 3.1 flash-image master → sharp. |
| `assets/icon-256x256.png` | ✅ generated (2026-11-02) | Retina variant of the icon. |
| `assets/banner-772x250.png` | ✅ generated (2026-11-02) | Center-cropped 3.088:1 strip. |
| `assets/banner-1544x500.png` | ✅ generated (2026-11-02) | Retina variant of the banner. |
| `assets/screenshot-1.png` | ✅ captured | Settings page before configuration (warning notice). |
| `assets/screenshot-2.png` | ✅ captured | Settings page after configuring + saving (success notice, masked credentials). |
| `assets/screenshot-3.png` | ✅ captured (2026-11-22) | Stored redirects section — provider detected, export enabled, token masked. |
| `assets/screenshot-4.png` | ✅ captured (2026-11-22) | Managed-frontend revalidation — endpoint set, bearer token masked. |
| `assets/screenshot-5.png` | ✅ captured (2026-12-25) | Settings screen with the "Get NV oOS Complete" upsell card (optional purchase). |
| `blueprints/blueprint.json` | ✅ generated (2026-12-02) | wp.org **Live Preview** blueprint. Mirrors SVN `assets/blueprints/blueprint.json`. Installs Redirection, seeds the demo, and lands on Settings → Forge Bridge. Source + rollout notes: `../blueprints/README.md`. |

## Regenerating screenshots

The QA stack must be running with the plugin active:

```bash
# Symlink the plugin into the QA site's plugins dir (once):
docker exec oos-wp sh -c \
  'ln -sfn /var/www/html/wp-content/plugins/mcp-ai-wpoos/plugins/nvoos-forge-bridge \
   /var/www/html/wp-content/plugins/nvoos-forge-bridge'

# Activate (CLI container needs the repo bind mount for the symlink target):
MSYS_NO_PATHCONV=1 docker run --rm --user 33:33 --network oos-wp_default \
  -v oos-wp_wp_core:/var/www/html \
  -v F:/GITHUB/mcp-ai-wpoos:/var/www/html/wp-content/plugins/mcp-ai-wpoos \
  -e WORDPRESS_DB_HOST=oos-wp-db -e WORDPRESS_DB_NAME=wordpress \
  -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
  wordpress:cli-php8.2 sh -c \
  'php -d memory_limit=512M /usr/local/bin/wp plugin activate nvoos-forge-bridge --path=/var/www/html'

# Capture (plugin must be in the unconfigured state first; the script fills
# and saves the form for screenshot 2, so reset options between runs):
node bin/capture-nvoos-forge-bridge-screenshots.js

# Screenshots 3 and 4 are scoped section captures and are safe to run against
# a configured site. Save a revalidate URL/token and an export token first so
# the credential fields render their masked placeholders:
node bin/capture-nvoos-forge-bridge-sections.js
```

Reset the plugin state between capture runs (screenshot 1 needs the
unconfigured state):

```bash
MSYS_NO_PATHCONV=1 docker run --rm --user 33:33 --network oos-wp_default \
  -v oos-wp_wp_core:/var/www/html \
  -v F:/GITHUB/mcp-ai-wpoos:/var/www/html/wp-content/plugins/mcp-ai-wpoos \
  -e WORDPRESS_DB_HOST=oos-wp-db -e WORDPRESS_DB_NAME=wordpress \
  -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress \
  wordpress:cli-php8.2 sh -c \
  'php -d memory_limit=512M /usr/local/bin/wp option delete nvoos_forge_bridge_rebuild_url --path=/var/www/html; \
   php -d memory_limit=512M /usr/local/bin/wp option delete nvoos_forge_bridge_rebuild_enabled --path=/var/www/html'
```

## Live Preview (blueprint)

The preview is delivered as an **asset**, so it can be updated without
shipping a plugin version. Two rules matter:

1. The preview installs the **published trunk build**. The blueprint must
   include its own `installPlugin` step for Forge Bridge: the directory only
   appends a fallback step when one is missing, and appends it at the END -
   after the seed - so the seed would run before the plugin exists. The
   directory forces `activate: true` on the self-install step.
2. Validate **both** shapes before copying the file to SVN:
   `php bin/make-forge-bridge-probe.php --shape=preview` runs the committed
   preview asset (self-install, then seed); `--shape=demo` validates the
   standalone blueprint. Expected results are listed in
   `../blueprints/README.md`.

Regenerate with `php bin/generate-forge-bridge-blueprint.php`, then copy
`.wordpress-org/blueprints/blueprint.json` to the SVN checkout's
`assets/blueprints/blueprint.json` and commit assets only. Rolling back is
reverting that one file.

## Git discipline

`*.png` is ignored per-worktree via `.git/info/exclude` — stage captures
with `git add -f`. When the capture re-runs, verify the diff is a pixel
change and nothing else (`git diff --stat` after staging).

## Artwork (icon + banner)

Forge/hammer glyph on the NV brand palette (ADS core: accent `#0f6b4f`, ink
`#1a1a1a`, surface `#ffffff`), AI-generated with Gemini 3.1 flash-image
(hammer striking an anvil, white glyph + amber sparks on deep green) and
verified by vision analysis (no text, crisp at small sizes, crop-safe banner
edges). Regenerate + re-derive via:

```bash
# 1. Generate masters with the Gemini MCP tool (1:1 icon, 16:9 banner),
#    then process the returned URLs:
node bin/process-nvoos-forge-bridge-artwork.js <icon-url> <banner-url>
```

Outputs (all PNG):

- `source/icon-1024x1024.png`, `source/banner-master.png` — masters
- `icon-128x128.png`, `icon-256x256.png`
- `banner-772x250.png`, `banner-1544x500.png` (center-cropped strip)

## SVN upload runbook (post-submission)

0. Build the release ZIP: `python bin/build-nvoos-forge-bridge.py --version 0.3.4`
   → `build/nvoos-forge-bridge-v0.3.4.zip` (top-level folder,
   forward-slash entries).
1. `svn co https://plugins.svn.wordpress.org/nvoos-forge-bridge` (once).
2. Copy the plugin ZIP contents into `trunk/` and tag it
   `tags/0.3.4/` (Guideline 3 — trunk + tag per release).
3. Copy this directory's `assets/` into the SVN checkout's `assets/`.
4. Assets-only SVN commits do NOT change plugin visibility — the plugin
   goes public on the first `trunk/` code commit.
5. Commit per release, not per change (Guideline 14).
6. Re-run the PCP gate + `WPORG-REVIEW-18POINT-SIGNOFF.md` before every
   re-upload (version sweep: header, constant, readme Stable tag, POT).

The full 18-guideline checklist and reviewer-reply playbook live in
`.agents/skills/mcp-ai-wpoos-wporg-submission/SKILL.md`.
