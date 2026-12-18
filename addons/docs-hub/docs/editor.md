# Docs Editor (since v0.12.0)

The **Docs Editor** gives subject-matter experts a safe way to create and edit
documentation from WordPress admin — Markdown + frontmatter form, content
checks, sanitized preview, drafts and publishing, revisions with diff/restore,
media uploads and content-relative images — without Git. Engineers can keep
using Git: the editor only writes locally to the uploads content source, and
every save is a normal Markdown file committed to disk. Pages imported from
GitHub repositories can optionally be proposed as pull requests (see
[GitHub PR authoring mode](#github-pr-authoring-mode-since-v0130), off by
default).

The editor is **off by default**. Enable it under **Settings → NV oOS Docs
Hub → Docs Editor**, then open **Settings → Docs Editor**.

## Settings

| Setting | Default | Notes |
|---------|---------|-------|
| `editor_enabled` | `false` | Master switch for the editor screen, REST endpoints and the "Edit this page" link. |
| `editor_editable_sources` | `['uploads']` | Editable sources. Always intersected with the writable allowlist (`uploads` only in this version) — read-only sources (base plugin, addons, repo root, `.context`, remote repositories) can never become writable locally; remote pages can be proposed as pull requests when GitHub PR authoring is enabled. |
| `revisions_max` | `20` | Number of revisions kept per page (clamped 1–100). Oldest revisions are pruned first. |
| `github_pr_mode_enabled` | `false` | Master switch for GitHub PR authoring (see below). Requires a write-scoped token in the non-autoloaded option `nvoos_docs_hub_github_write_token` or the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant. |

## Capability model

- The editor checks the custom capability **`nvoos_docs_edit`**.
- `nvoos_docs_edit` is mapped through the `map_meta_cap` filter to a real
  WordPress capability. The default mapping is **`manage_options`**
  (administrators only).
- Change the mapping with the **`nvoos_docs_hub_edit_capability`** filter, e.g.
  to let Editors edit docs:

```php
add_filter( 'nvoos_docs_hub_edit_capability', function () {
    return 'edit_others_posts';
} );
```

Every editor REST route requires, in order: the editor enabled, the
`nvoos_docs_edit` capability and a valid `wp_rest` nonce (`X-WP-Nonce` header
or `_wpnonce` parameter). Unauthorized requests receive HTTP 403; failures
return `WP_Error` responses with machine codes.

## Editor screen

**Settings → Docs Editor** (`options-general.php?page=nvoos-docs-hub-editor`)
renders:

- **Page list** — every editable page from the manifest plus any Markdown
  files found in the uploads content root that have not been indexed yet
  (`in_manifest: false`), with a live filter and a **New page** button. When
  GitHub PR authoring is enabled with a token, remote-repository pages are
  appended with a **GitHub PR** badge (`propose: true`, `editable: false`).
- **Form** — title, description, slug (file path), order, status
  (published/draft/deprecated), type (tutorial/how-to/reference/explanation),
  tags, keywords, audience, owner, verification status + expiry, hidden,
  noindex, searchable, search boost, aliases, Markdown body and a change
  summary. Unknown frontmatter keys are preserved on save.
- **Content checks** — live lint items (errors and warnings) from the same
  engine as `wp nvoos-docs lint`, including frontmatter, heading structure,
  code fences, image alt text, anchors, verification expiry, ownership,
  staleness and asset checks.
- **Preview** — server-rendered HTML from `NV_oOS_Docs_Hub_Renderer`, filtered
  through the renderer's `wp_kses()` allowlist (raw HTML is escaped).
- **Revisions** — list of snapshots with **View changes** (line-based diff
  against current content) and **Restore** (confirms, snapshots the current
  content first, then writes the revision back).
- **Rename** — writes the new file, adds the old slug to frontmatter
  `aliases` (picked up by the Phase 4 301 redirect layer) and moves the
  revisions folder.
- **Insert media** — opens the WordPress media library (enqueued only on this
  screen with `wp_enqueue_media()`) and inserts `![alt](url)` at the cursor.
- **Rebuild status** — after a save, rename or restore an async rebuild is
  enqueued; the editor polls `GET /rebuild/status` every 1.5 s for up to 30 s
  and shows Queued / Building / Published (with a link to the settings rebuild
  panel).
- **Recent edits** — the last 20 entries of the edit audit log.
- **Remote pages (GitHub PR authoring)** — a remote page opens read-only: the
  frontmatter form, Markdown editor, lint and preview work as usual, while
  **Publish**, **Save draft**, **Insert media** and **Rename** are hidden and a
  **Propose change** button appears. A confirmation dialog names the
  owner/repository before any network request is made; the result notice links
  to the opened pull request.

The screen ships **no inline scripts** — all behaviour lives in
`assets/admin/docs-hub-editor.js` with localized config
(`window.NVOOS_DH_EDITOR`) and scoped styles (`assets/admin/docs-hub-editor.css`).
Settings-page assets are not loaded on the editor screen.

### Drafts and publishing

Saving with **Save draft** sets frontmatter `status: draft`; **Publish** sets
`status: published`. The public manifest already hides draft pages from
visitors who cannot edit (see `NV_oOS_Docs_Hub_Visibility`), so a draft is
never public even after the rebuild completes. Editors can still preview
drafts in the SPA.

### Initial deep link

`options-general.php?page=nvoos-docs-hub-editor&slug={slug}` opens the editor
with that page loaded (invalid slugs are discarded).

## Safe writer

`NV_oOS_Docs_Hub_Writer` (`includes/class-nvoos-docs-hub-writer.php`) is the
only class that mutates content files:

- **Path validation** — relative paths must be lowercase segments
  (`[a-z0-9_-]`), end in `.md`, have no leading slash, no `..`, no `//`, at
  most 6 directory levels and 200 characters.
- **Containment** — every existing path segment is checked with `is_link()`;
  the target's real parent must resolve inside the uploads content root.
- **Atomic writes** — temp file in the same directory with `LOCK_EX`, then
  `rename()`. A failed write leaves no temp file behind.
- **Size cap** — 1 MB per document.
- **Editable sources** — an existing page is only editable when its manifest
  source is in the editable allowlist (`uploads` only); remote/read-only pages
  return `not_editable` (403).
- **No-op detection** — saving identical body + frontmatter returns
  `unchanged: true` with no write, no snapshot and no rebuild.

Error codes: `invalid_path`, `not_editable`, `too_large`, `already_exists`,
`write_failed`, `not_found`, `invalid_slug`, `invalid_content`, `invalid_root`,
`read_failed`.

## Revisions

`NV_oOS_Docs_Hub_Revisions` (`includes/class-nvoos-docs-hub-revisions.php`)
stores snapshots under:

```
wp-content/uploads/nvoos-docs-hub/revisions/{slug-with-__}-{md5-8}/{id}.md
wp-content/uploads/nvoos-docs-hub/revisions/{slug-with-__}-{md5-8}/{id}.json
```

- Revision ID format: `Ymd\THis\Z-u{user_id}-{6hex}` (UTC timestamp, user ID,
  random suffix).
- Each `{id}.json` sidecar stores `slug`, `user_id`, `message`, `created_at`,
  `timestamp` and `bytes` (never page content).
- `snapshot()` runs before every update/rename and before restore's write;
  snapshots are pruned to `revisions_max` (oldest first).
- `diff()` is a bounded line-based LCS (1200 lines / 250,000 cells / 2000
  changes) between two revision IDs or a revision and `current`.
- `restore()` snapshots the current file first, then writes the revision
  content back atomically and logs a `restore` action.
- Uninstall removes the revisions tree (symlink-safe); the uploads content
  folder is removed by uninstall as before.

## REST API

Namespace `nvoos-docs/v1`. All routes require `editor_enabled`,
`nvoos_docs_edit` and a `wp_rest` nonce; responses carry
`Cache-Control: no-store`.

| Route | Method | Purpose |
|-------|--------|---------|
| `/editor/pages` | GET | List editable pages + metadata (`types`, `statuses`, `verification_statuses`, `revisions_max`, `editable_sources`). |
| `/editor/page?slug=` | GET | Read a page: body (without frontmatter), frontmatter, lint items, revisions list. |
| `/editor/save` | POST | Create (`new_path`) or update (`slug`) with `content`, `frontmatter`, `status` (`publish`/`draft`/`deprecated`) and optional `message`. Returns lint + rebuild summary. |
| `/editor/preview` | POST | Render sanitized HTML (`{ html, lint }`) from `content` + `frontmatter` without writing. |
| `/editor/revisions?slug=` | GET | List revisions (newest first). |
| `/editor/diff?slug=&from=&to=` | GET | Line diff (`from`/`to` = revision ID or `current`). |
| `/editor/restore` | POST | Restore a revision (`slug`, `id`); snapshots current first; enqueues rebuild. |
| `/editor/rename` | POST | Rename a page (`slug`, `new_slug`); old slug becomes an alias; enqueues rebuild. |
| `/editor/media` | POST | Multipart image upload (`file`, optional `directory`, `slug`); returns `{ relative_path, filename, mime, bytes, url, relative_link?, markdown? }`. |
| `/editor/propose` | POST | Propose a remote page change as a GitHub pull request (`slug`, `content`, `frontmatter`, optional `message`, required `confirm: true`); returns `{ slug, owner, repo, path, base, branch, title, pr_number, pr_url, commit, message, relative_path, lint }`. See [GitHub PR authoring mode](#github-pr-authoring-mode-since-v0130). |

`GET /editor/pages` includes a `github_pr: { enabled, available }` object and
appends remote pages when PR authoring is available; local page rows carry
`editable: true, propose: false`. `GET /editor/page` returns remote pages with
`source: remote`, `editable: false`, `propose: true` and a
`remote: { owner, repo, path, remote_url }` block.

Frontmatter submitted through `/editor/save` is recursively sanitized (arrays,
scalars, maps; key characters `[A-Za-z0-9_-]`; depth ≤ 4) and the known enum
keys (`status`, `type`, `verification.status`) are validated before writing.
Save/restore/rename enqueue an async rebuild via
`NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async()`.

## Media uploads and relative assets

`NV_oOS_Docs_Hub_Media` (`includes/class-nvoos-docs-hub-media.php`):

- **Uploads** — allowlist `png`, `jpg`, `jpeg`, `webp`, `gif`, `avif`; **SVG
  and everything else are rejected** (HTTP 415). Maximum size 5 MB. The
  detected MIME type is verified with `wp_check_filetype_and_ext()` so a
  renamed PHP/SVG file is rejected even when its extension is allowed. Files
  are stored with unique names inside `uploads/nvoos-docs-hub/content/{folder}`
  (default `assets`), written atomically (temp + rename), with symlink checks
  on every directory segment.
- **Permissions** — `/editor/media` requires `nvoos_docs_edit` **and**
  `upload_files`.
- **Public asset route** — content-relative files are served through
  `/{route_base}/_assets/{relative_path}` (rewrite rule added before the page
  and Markdown rules; skipped automatically when the route base collides with
  a page or reserved slug). The route serves only allowlisted image
  extensions from inside the uploads content root (realpath containment,
  symlink rejection, no directory listing), with `Content-Type`,
  `Content-Length`, `Cache-Control: public, max-age=86400`,
  `X-Content-Type-Options: nosniff`, weak `ETag`, `Last-Modified` and
  `If-None-Match` → 304. It is excluded from the routes rate limiter so image
  grids are not throttled.
- **Relative URL rewriting** — both the PHP renderer and the SPA resolve
  relative image sources (`diagram.png`, `./images/a.png`, `../assets/a.png`)
  against the page's directory and rewrite them to
  `{asset_base_url}/{resolved}`. Absolute URLs, protocol-relative URLs,
  site-root paths (`/wp-content/...`) and non-image extensions are left
  untouched. Pre-rendered HTML and the hydrated SPA produce the same URL.
- **Config** — the shortcode/block config includes `asset_base_url` (e.g.
  `https://example.com/docs/_assets`), passed to the renderer at rebuild time
  and to the SPA image component (`ContentArea`), which also sets
  `loading="lazy"` and `decoding="async"`.
- **Lint** — `image_missing_alt` (existing), plus `unsupported_asset`,
  `missing_asset` and `oversized_asset` warnings for content-relative images
  (disk checks only run for pages inside the uploads content root or unsaved
  editor content, so repository docs never produce false positives).

## "Edit this page" link

When the editor is enabled and the current user has `nvoos_docs_edit`:

- `build_config()` includes `editor_enabled`, `can_edit: true` and
  `editor_url_template`
  (`wp-admin/options-general.php?page=nvoos-docs-hub-editor&slug={slug}`).
- The SPA footer (`PageFooter`) shows **✏ Edit this page** linking to the
  admin editor (slug URL-encoded).
- Visitors and users without the capability see no editor config and keep
  the existing **✏ Edit on GitHub** link (when configured).

The config is computed server-side per request; no editor URL is exposed to
non-editors.

## Audit log, privacy and uninstall

- `NV_oOS_Docs_Hub_Edit_Log` stores a bounded ring buffer (200 entries) in the
  non-autoloaded option `nvoos_docs_hub_edit_log`. Entries record `time`,
  `user_id`, `slug`, `action` (`create`, `update`, `rename`, `restore`,
  `propose`) and optional `meta` (`new_slug`, `revision`, `message`, `branch`,
  `pr_url`). Page content is never stored.
- The editor screen shows the 20 most recent entries.
- Suggested privacy policy content explains the edit audit log.
- The WordPress personal-data exporter includes the matching user's edit-log
  entries (`group_id: nvoos-docs-hub-edits`, including the **Branch** and
  **Pull request** fields for proposals) matched by the user account that
  owns the email address; the eraser anonymises those rows (user link
  removed, slug/action/timestamp kept) and reports the count alongside
  feedback rows.
- Uninstall deletes `nvoos_docs_hub_edit_log`, the GitHub write token option
  `nvoos_docs_hub_github_write_token`, removes the revisions tree and the
  uploads cache/content folder, and drops the plugin tables/options (editor
  settings live inside `nvoos_docs_hub_settings`, which is deleted).

## Filters

| Filter | Default | Description |
|--------|---------|-------------|
| `nvoos_docs_hub_edit_capability` | `manage_options` | WordPress capability that grants `nvoos_docs_edit`. |
| `nvoos_docs_hub_editable_sources` | `['uploads']` | Editable source IDs; always intersected with `['uploads']`. |
| `nvoos_docs_hub_revisions_max` | `20` | Revisions kept per page (clamped 1–100). |
| `nvoos_docs_hub_media_max_bytes` | `5242880` | Maximum upload size in bytes. |
| `nvoos_docs_hub_media_extensions` | `png, jpg, jpeg, webp, gif, avif` | Allowed image extensions; always intersected with the hard allowlist (no SVG). |
| `nvoos_docs_hub_asset_base_url` | `{home}/{route_base}/_assets` | Public base URL for content-relative assets. |

## GitHub PR authoring mode (since v0.13.0)

Optional and **off by default**. Editors can propose changes to pages imported
from GitHub repositories by opening a pull request — no local file is written
and pull requests are never merged automatically.

### Settings and token

- Enable **GitHub PR Authoring** under **Settings → NV oOS Docs Hub**
  (`github_pr_mode_enabled`), and save a GitHub token with write access to
  repository **Contents** and **Pull requests** — a fine-grained token with
  Contents and Pull requests read/write, or a classic token with the `repo`
  scope. Alternatively define the `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant
  in `wp-config.php` (the constant wins over the stored option).
- The token is stored server-side in the non-autoloaded option
  `nvoos_docs_hub_github_write_token`, masked to its last four characters in
  the settings, never localized to JavaScript, never returned in settings
  arrays or error messages, and deleted on uninstall.
- PR authoring is only available when the toggle is on **and** a token is
  configured (`is_available()`). Without a token, remote pages are neither
  listed nor readable and `POST /editor/propose` returns `pr_token_missing`.
- In `GET /editor/pages`, `github_pr.enabled` reports the toggle and
  `github_pr.available` reports toggle + token.

### Flow

`NV_oOS_Docs_Hub_GitHub_PR::propose()` performs these steps in order:

1. Resolve the base branch: `GET /repos/{owner}/{repo}` returns
   `default_branch`; if the remote-repo setting's `ref` names an existing
   branch (`GET /repos/{owner}/{repo}/git/ref/heads/{branch}`) it is used as
   the PR base, otherwise the default branch is used. Branch-style
   `refs/heads/…` values are accepted; `HEAD`, commit SHAs and tag refs fall
   back to the default branch.
2. Create branch `nvoos-docs-{slug}-{UTC timestamp}` (`POST
   /repos/{owner}/{repo}/git/refs`, sanitized to `[a-z0-9-/]`, max 80 chars).
3. Read the current file SHA on the new branch (`GET
   /repos/{owner}/{repo}/contents/{path}?ref={branch}`). A missing file returns
   `file_not_found`.
4. Commit the composed Markdown document (body + frontmatter via
   `NV_oOS_Docs_Hub_Writer::compose()`, 1 MB cap) with the Contents API (`PUT
   /repos/{owner}/{repo}/contents/{path}`); the commit/PR title is `Docs:
   update {slug}` plus the optional change summary.
5. Open the pull request (`POST /repos/{owner}/{repo}/pulls`) with a sanitized
   title and body (page slug, repository path, summary, site name/URL, and a
   note that it was opened by an editor and not merged automatically). **No
   merge endpoint is ever called.**

Requests go only to `https://api.github.com` (`validate_api_url()` rejects
other hosts, non-HTTPS URLs, credentials and non-443 ports) through
`wp_safe_remote_request()` with no cookies, redirects disabled, a 20 s timeout,
a 1 MB response cap and the `X-GitHub-Api-Version: 2022-11-28` header.
Repository paths are validated (`sanitize_repo_path()` — no `..`, no empty
segments, `[A-Za-z0-9_.\-/]` only, ≤ 400 chars) and URL-encoded per segment.

### Error codes

| Code | Typical cause | HTTP status |
|------|---------------|-------------|
| `pr_disabled` | PR authoring toggle is off | 403 |
| `pr_token_missing` | No write token configured | 403 |
| `confirmation_required` | `confirm` flag missing on `/editor/propose` | 400 |
| `not_remote` | Page is not a remote-repository page | 400 / 409 |
| `too_large` | Composed document exceeds 1 MB | 413 |
| `github_auth` | GitHub returned 401 (bad token) | 403 |
| `github_forbidden` | 403 without a rate limit (missing scope/permission) | 403 |
| `github_rate_limited` | 403 with zero remaining quota or 429; includes `retry_after` | 429 |
| `github_not_found` | 404 from GitHub (repo/branch/file) | 404 |
| `file_not_found` | File missing after the branch was created | 404 |
| `branch_exists` | 422 “Reference already exists” | 409 |
| `github_conflict` | 409 from GitHub | 409 |
| `github_unprocessable` | Other 422 validation error | 422 |
| `github_unavailable` | GitHub 5xx | 503 |
| `github_timeout` / `github_unreachable` | Transport failure | 503 |
| `github_malformed` / `github_response_too_large` | Invalid JSON or oversized response | 502 |

Any occurrence of the stored token in a provider error message is replaced
with `[redacted]` before the error is returned.

### UI behaviour

- Remote pages appear in the page list with a **GitHub PR** badge; opening one
  shows the remote-page notice (owner/repo).
- **Publish**, **Save draft**, **Insert media** and **Rename** are hidden and
  the **Propose change** button is shown instead. Revisions and media uploads
  do not apply to remote pages.
- Clicking **Propose change** shows a confirmation dialog naming
  `owner/repo`; confirming calls `POST /editor/propose` with `confirm: true`.
  On success a notice shows the pull request number, branch and a **View pull
  request** link (`rel="noopener noreferrer"`); on failure the sanitized error
  message is shown.
- Browser links: remote pages still link to "Edit on GitHub" in the browser
  when a repository URL is configured; the **Edit this page** admin link
  continues to target uploads pages only.

### Audit, privacy and uninstall

- Proposals record a `propose` edit-log entry with `message`, `branch` and
  `pr_url` metadata (never page content).
- The privacy exporter adds the `Proposed change` action label plus **Branch**
  and **Pull request** fields; the eraser anonymises proposal rows the same
  way as other edit-log entries.
- `uninstall.php` deletes `nvoos_docs_hub_github_write_token`.

## WordPress.org compliance notes

- Capability checks and `wp_rest` nonces on every editor route; `upload_files`
  additionally required for media.
- All output escaped (`esc_html`, `esc_attr`, `esc_url`); preview HTML passes
  through the renderer's `wp_kses()` allowlist; `innerHTML` is used only with
  that server-sanitized preview HTML (documented trust boundary); the pull
  request link is built with DOM APIs and `noopener noreferrer`.
- No inline `<script>` or inline event handlers in admin markup; assets are
  enqueued only on the editor screen.
- Outbound HTTP: the editor itself makes none. GitHub PR authoring is opt-in
  (off by default + write token), only contacts the fixed `api.github.com`
  host over HTTPS via `wp_safe_remote_request()`, only runs after an explicit
  confirmed editor action, never merges a pull request, and is disclosed in
  readme.txt under **External Services** and **Privacy**.
- File operations are confined to the uploads content root with symlink and
  containment checks; uploads use an extension + MIME allowlist and reject
  SVG.
- Uninstall removes the edit log, the GitHub write token and revisions;
  privacy policy, exporter and eraser cover the edit log.
- The GitHub write token is never localized to JavaScript, never echoed in
  settings markup (masked last-4 only), never included in settings arrays, and
  redacted from provider error messages.
