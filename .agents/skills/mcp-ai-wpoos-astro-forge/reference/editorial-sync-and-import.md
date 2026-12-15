<!-- Split out of ../SKILL.md on 2026-12-11 to keep the main skill under
     Zed's ~100 KB load limit. -->

## Editorial sync and import (2026-12-11)

A staging CMS is often a backup: its posts stop years before the live site,
while its directory data is the only copy. When a forged build merges live
editorial with staging directory data, CI cannot rebuild faithfully until the
CMS is current. Measure and import the gap before wiring CI.

### Measure the gap first

- Compare posts by **slug**, not ID: a staging backup may share IDs for the old
  posts but have no rows for newer ones.
- Read `X-WP-Total` and the newest `date` on both sides; list the missing slugs.
- Compare categories/tags by slug, and compare the **directory CPT and REST
  shape** (`listings` vs a normalized `mcp_ai_place`, for example). An import
  fixes editorial counts but not a collection mismatch.

### Read the live archive

- A WAF may answer `520` for the REST API when a browser User-Agent is sent;
  curl's default UA can succeed. Try both, with retries and backoff.
- Page with `per_page=20&_fields=id,slug,date,...`. `per_page=100` can trip
  rate limits; the smaller page is slower but reliable.
- Media URLs may redirect; download with `curl -L --fail` and verify the bytes,
  not just the HTTP status.

### Import idempotently

- Match posts by slug and skip existing ones. Write a manifest
  (`{ liveId, slug, targetId }`) after each create so a timeout is resumable.
- Create terms first. **Paginate** `categories` and `tags`: a target can have
  more than 100, and the missing one is often beyond page 1.
- A duplicate term returns HTTP 400 `term_exists`; reuse
  `data.term_id` or `additional_data[0]` instead of failing the post.
- Map authors by slug; fall back to the admin user when the live author does not
  exist on the target.
- Preserve `slug`, `date`, and `status`; map category/tag IDs; attach the
  featured image.
- Media: download the live `source_url`, upload through the REST `media`
  endpoint with a dedicated application password, and reuse a media manifest
  (shared featured images must not be uploaded twice). On a Cloudflare `524`
  during upload, import server-side instead:
  `wp media import <url> --post_id=<id> --featured_image`.
- Without `context=edit`, the live REST returns `content.rendered`; the import
  is display-correct but may appear as classic/freeform content in the editor.
- Run the import with a generous timeout. Media processing dominates; if it is
  killed, re-run — slug checks and manifests make it resume.

### Credentials and access

- Create a dedicated application password:
  `wp user application-password create <user> <name> --porcelain`.
  Keep the plaintext out of the repo, delete it after the run, and revoke the
  password when it is no longer needed.
- On Cloudways, the app webroot is
  `/home/master/applications/<sys_user>/public_html`; `wp` works there.
- A local Docker CMS needs its own application password, created through the
  compose WP-CLI service.

### Verify and rebuild

- Target post count and newest date match the live site.
- Spot-check a new post: title, content, featured image, terms, permalink.
- The staging **front end** may still serve a holding page ("under
  construction") while `/wp-json/` is current. The forge reads REST, so verify
  the API, not the HTML title.
- Rebuild, confirm the page-count delta (the stories archive, home page and
  sitemap should include the newest post), then republish the mirror branch.

Gotchas that cost a run: `per_page=100` WAF blocks, target term pagination,
`term_exists` misread as a failure, a media `524` treated as a missing file,
and a browser UA on a Cloudflare-fronted REST API.
