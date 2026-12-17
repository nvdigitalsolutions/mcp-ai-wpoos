# Recurring bug classes in standalone WordPress plugins

These are the defects that pass **Plugin Check, PHPCS, `php -l` and a green
unit-test suite** and only surface in a real WordPress request. Every one of
them has shipped in an NV oOS standalone plugin at least once. Run this sweep
before *every* submission, and again after any change to storage, redirects,
JSON import, or admin markup.

Origin: the `nvoos-design-system` 1.0.0 pass (2026-11-28), where a reviewer
report (enqueue / sanitise / escape / prefix / direct-AI-provider) was fixed
and a full Docker QA then found four more defects nobody had flagged.

---

## The 10-minute sweep

**Automated:** `python bin/audit-plugin-bug-classes.py addons/<slug> [more…]`
— runs checks 1–8 below and prints `OK` / `REVIEW` per class with file:line
evidence. It is a *signal* scanner: every `REVIEW` needs a human look, and it
deliberately knows about the common false positives (email/export builders
that legitimately print `<style>`, JSON download handlers that `echo $json`,
REST routes whose `sanitize_callback` already cleaned the input, activation
pages that write a literal shortcode, `phpcs:ignore … EscapeOutput`
annotations, class-only files without an `ABSPATH` guard).

Fleet baseline (2026-11-28, 38 plugin dirs): 19 signals, 0 crashes — the
classes only bite the plugins that store rich HTML, redirect after an action,
or parse untrusted JSON. Use the signal count to decide depth:

| Tier | Plugins | Depth |
|---|---|---|
| **A — live on wp.org** | docs-hub, content-graph, forge-bridge | static sweep every release + full Docker QA before every upload |
| **B — submitting** | design-system | one full Docker QA pass (the checklist below) before the first upload |
| **C — internal / Pro addons** (27) | `addons/pro`, document-editor, media-studio, … | static sweep once as a baseline; fix by severity when the plugin is next touched, not repo-wide |
| **D — examples / demos** (14) | `examples/*` | boot smoke only — they do not ship |

`embedded` and `page-agent` are **checked but not wp.org-bound** (internal
builds, no directory submission planned). They were swept in the same
2026-11-28 baseline and their results are kept as reference points:
`embedded` 1 benign signal (a clamped float on an untrusted dimension),
`page-agent` clean (0 signals). Do not move them to Tier B without a
deliberate decision to submit.

Raw commands, when you want them by hand:

```sh
cd addons/<slug>

# 1. KSES-sensitive writes (custom post types storing markup)
grep -rn "wp_insert_post\|wp_update_post" includes/ --include="*.php"

# 2. Redirects that must carry user feedback
grep -rn "wp_safe_redirect\|wp_redirect" includes/ --include="*.php"
grep -rn "add_settings_error" includes/ --include="*.php" | wc -l

# 3. Arithmetic / numeric casts on untrusted input
grep -rn "0 + \|(float) \|(int) " includes/ --include="*.php"

# 4. Raw asset output and inline handlers
grep -rn "<style\|<script" includes/ --include="*.php"
grep -rn "on\(submit\|click\|change\|load\|error\)=" includes/ --include="*.php"

# 5. Unescaped echo
grep -rn "echo \$" includes/ --include="*.php" | grep -v "esc_\|wp_kses\|wp_json"

# 6. json_decode sites (each must validate before use)
grep -rn "json_decode" includes/ --include="*.php"

# 7. Hook drift: code vs README
grep -rhoE "(apply_filters|do_action)\(\s*'[a-z0-9_]+'" includes/ \
  | sed -E "s/.*'([a-z0-9_]+)'/\1/" | sort -u > /tmp/hooks-code.txt
grep -oE '`(nvoos_nds_|nds_)[a-z0-9_]+`' README.md | tr -d '`' | sort -u > /tmp/hooks-docs.txt
comm -23 /tmp/hooks-code.txt /tmp/hooks-docs.txt   # hooks missing from docs

# 8. Direct-access guard on every runtime PHP file
for f in $(find . -name "*.php" -not -path "./tests/*"); do
  grep -q "defined( 'ABSPATH' )" "$f" || echo "MISSING GUARD: $f"
done   # uninstall.php uses WP_UNINSTALL_PLUGIN instead — that is correct

# 9. Every admin-post handler has both checks
grep -c "current_user_can( 'manage_options' )" includes/class-*-plugin.php
grep -c "check_admin_referer" includes/class-*-plugin.php   # counts must match handlers

# 10. Bundled assets that phone home or load a remote SDK
grep -o -E "https?://[a-zA-Z0-9._/-]+" assets/dist/*.js \
  | sed -E 's#(https?://[^/]+).*#\1#' | sort -u
# allowlist: w3.org schemas, license/source banners, library doc links.
# Anything else (analytics, cast, oembed, clock sync) must be removed.
grep -n "cast_sender\|gstatic\|litix\.io\|time\.akamai\|noembed\|loadCastFramework" assets/dist/*.js

# 11. Credential / app-password auth must hand the user to handlers
grep -rn "wp_set_current_user" includes/ --include="*.php"
grep -rn "validate_token\|is_token_format" includes/ --include="*.php"

# 12. Object-level authorization for every attachment ID that crosses a boundary
grep -rn "attachment_id\|attachment'\]" includes/ --include="*.php" | grep -v "absint(\|get_post_meta"
grep -rn "'read'\|read_post" includes/ --include="*.php"

# 13. PHP 8.4 implicit-nullable deprecations (compile-time)
grep -rnE "function [a-zA-Z_]+\([^)]*[A-Za-z_\\\\]+ \\$[a-zA-Z_]+ *= *null" includes/

# 14. Dynamic gettext (variable text/context/domain)
grep -rnE "(^|[^a-zA-Z_])(__|_e|_x|esc_html__|esc_attr__)\(\s*\\$" includes/

# 15. Unnecessary core admin includes
# wp_upload_bits() lives in wp-includes/functions.php; only image.php is
# needed for wp_generate_attachment_metadata().
grep -rn "wp-admin/includes/file.php" includes/
```

---

## 1. KSES silently strips markup from custom-post-type content

**Symptom.** A seeder or importer stores HTML; later the layout is broken, CSS
blocks are gone, `<!DOCTYPE>` is missing, audit scores drop, email clients
render an unstyled fragment. Looks like "the template file is wrong".

**Why static gates miss it.** KSES runs as a *filter* inside
`wp_insert_post()` (`content_save_pre` → `wp_filter_post_kses`), only when
`current_user_can( 'unfiltered_html' )` is false. That is **every front-end
request** (where an `init`-hooked seeder runs), **cron**, and **WP-CLI**. Unit
tests often run as an administrator on single site, where the capability *is*
present — so the suite is green.

**Detection.** Compare a stored post's content with the source file:

```sh
wp eval '$p = get_page_by_path( "letterhead", OBJECT, "nvoos_nds_email" );
  echo strlen( $p->post_content ), " ", ( false !== stripos( $p->post_content, "<style" ) ? "style ok" : "STYLE STRIPPED" );'
```

**Fix.** Validate with your own allow/deny validator first, then lift KSES for
the single write:

```php
$safe = My_Validator::validate( $html );      // rejects scripts/frames/handlers
if ( is_wp_error( $safe ) ) { return $safe; }

$lifted = false;
if ( ! current_user_can( 'unfiltered_html' ) ) {
    kses_remove_filters();
    $lifted = true;
}
$post_id = wp_insert_post( wp_slash( $postarr ), true );
if ( $lifted ) {
    kses_init_filters();
}
```

**Regression test.** `wp_set_current_user( 0 )`, call the write path with a
document containing `<!DOCTYPE>`, `<style>` and VML, assert all three survive
*and* that `wp_kses_post()` still strips `<script>` afterwards.

**Never** "fix" this by requiring `unfiltered_html`, and never store the HTML
in an option instead — the preview and the editor both need a post.

---

## 2. Admin notices vanish across `admin-post.php` redirects

**Symptom.** Activate / save / import / delete "does nothing" — the action
actually ran (state changed) but no message appears, so the user retries and
double-applies.

**Why static gates miss it.** `add_settings_error()` only appends to the
in-request `$wp_settings_errors` global. Core's `settings_errors()` merges the
`settings_errors` transient **only when `$_GET['settings-updated']` is set**
(see `get_settings_errors()` in `wp-admin/includes/template.php`). A plain
`wp_safe_redirect()` therefore drops every message.

**Detection.** Submit a form that always fails (e.g. import a template with
`<script>`) and check the landing page for a `.notice`.

**Fix.** Carry notices yourself, user-scoped:

```php
// after the action, before redirect
$errors = get_settings_errors();
if ( ! empty( $errors ) ) {
    set_transient( self::NOTICE_KEY . '_' . get_current_user_id(), $errors, 5 * MINUTE_IN_SECONDS );
}
wp_safe_redirect( $redirect );
exit;

// on the destination page
foreach ( self::consume_admin_notices() as $notice ) {
    wp_admin_notice( $notice['message'], array( 'type' => $notice['type'], 'dismissible' => true ) );
}
```

Also: call `settings_errors()` **once** per page — it deletes the core
transient on first use, so a second scoped call renders nothing.

**Regression test.** Set the transient for user 1, assert `consume()` returns
it and clears it; assert user 2 sees an empty array.

---

## 3. Arithmetic on untrusted JSON crashes (or silently corrupts)

**Symptom.** A malformed DTCG/JSON import throws
`TypeError: Unsupported operand types: int + string` and white-screens the
admin, or a colour silently becomes `#ff0101`.

**Why.** `0 + 'wide'` is a fatal `TypeError` in PHP 8. `(float) array()` is
**not** an error — it returns `1.0`. So the same unchecked input either kills
the request or produces a wrong value, depending on the cast style.

**Detection.** Feed every importer a document where each numeric field is
`"x"`, `[]`, `{}` and `null`, and assert a clean `WP_Error`/error entry rather
than a fatal.

**Fix.** One helper, used everywhere before any cast:

```php
private static function numeric_or_null( $value ) {
    if ( is_int( $value ) || is_float( $value ) ) { return (float) $value; }
    if ( is_string( $value ) && is_numeric( trim( $value ) ) ) { return (float) trim( $value ); }
    return null;
}
```

Then branch to an error string. Do the same for array components
(`$color['components'][0]`), alpha channels, dimension/duration values, and
`$entry['$value']` (guard with `is_scalar()` before `(string)`).

**Regression test.** Non-numeric component, non-numeric alpha, non-numeric
dimension, non-numeric duration — each asserts `''` value **plus** a non-empty
error list.

---

## 4. The same CSS class on a container and its control

**Symptom.** A preview pane renders at 300 px, or doubles its border, or the
layout jumps only on some pages. Works in isolation, breaks inside the real
wrapper.

**Why.** `.foo { width:100%; height:640px; border:1px }` applied to **both**
`<div class="foo">` and the `<iframe class="foo">` inside it. The outer box
takes the iframe's dimensions and the iframe takes the outer box's.

**Detection.** For every class that sets `width`, `height`, `border` or
`overflow` in the admin CSS, count how many element types use it:

```sh
grep -n "width\|height\|border\|overflow" assets/css/admin.css
grep -rn 'class="nvoos-nds-preview' includes/    # parent + child?
```

**Fix.** One class per role: `.nvoos-nds-preview-frame` (container) and
`.nvoos-nds-preview-iframe` (control), each with only its own rules.

**Also check** `srcdoc` previews: `esc_attr()` the document, keep
`sandbox=""` (empty = maximum restriction), and give the iframe an explicit
height so it cannot collapse.

---

## 5. Empty-state forms (render assumes a resolved record)

**Symptom.** On a fresh install a settings box shows an empty heading and a
form that, when submitted, replies "record not found". Or a preview area is a
blank grey rectangle.

**Why.** `render_*()` methods assume an active template / selected post / saved
option exists. "Default off" features make that the *normal* first-run state.

**Detection.** Deactivate → delete the plugin's options → reload every admin
tab and look for empty headings, orphan forms, or text areas with no context.

**Fix.** Every renderer that depends on a record gets an explicit branch:

```php
if ( ! $active ) {
    echo '<p class="description">' . esc_html__( 'No template is active yet…', '…' ) . '</p>';
    return;
}
```

**Regression test.** Delete the option, render the tab into a buffer, assert
the explanatory copy is present and the form action is absent.

---

## 6. Silent no-ops

**Symptom.** "Import succeeded" with nothing imported; "saved" with no change.

**Fix.** When an operation completes without errors but changed nothing, emit a
warning ("No recognised tokens were found in the document; nothing was
changed."). Do not rely on the absence of errors to mean success.

---

## 7. Docs drift (hooks, options, scripts)

**Symptom.** README documents a filter that no longer exists, or a `bin/`
script that was deleted; integrators copy it and nothing happens.

**Detection.** The hook diff in the sweep. Also grep the docs for `bin/` and
option names and confirm each file/key exists.

**Rule.** If a hook is renamed, it ships in the same release **and** appears in
the Upgrade Notice. If a script is replaced (e.g. PHP → Python), update the
README in the same commit.

---

## 8. Enqueue compliance (the reviewer's favourite finding)

- No hand-rolled `<style id="…">` or `<script>` in PHP. Register a handle
  (`wp_register_style( 'handle', false )`) and `wp_add_inline_style()` on
  `wp_enqueue_scripts` / `admin_enqueue_scripts`.
- No inline event handlers. Put the message in a `data-*` attribute
  (`data-nvoos-nds-confirm="…"` with `esc_attr__( … )`) and bind it from an
  already-enqueued script. Inline handlers are not a PCP finding but a human
  reviewer will raise them, and the copy is untranslatable.
- Grep the CSS a second time after refactors: a selector that only exists in
  the stylesheet (because the class was renamed) is invisible to every gate.

---

## 9. Features that mutate user output must default to off

Email wrapping, content rewriting, header injection, redirects. A design /
branding plugin must not silently rebrand every outgoing email on activation.
Ship the feature off, require an explicit choice (template **and** delivery
mode), and say so in the readme and the reviewer note. Then the "does it
change my site on activation?" answer is a one-liner.

---

## 10. Destructive QA operations (process safety)

- **Never `wp plugin uninstall` a bind-mounted plugin.** WordPress deletes
  `wp-content/plugins/<slug>` recursively — with a bind mount that is the
  **host source tree**. It destroyed a working directory mid-session. Instead:
  `cp -r` the plugin into the container volume, or exercise the cleanup by
  calling it from `wp eval-file`.
- Keep the source of truth in git **and** stage a ZIP-shaped snapshot before
  any destructive run. The recovery path in that incident was the tree staged
  by the Plugin Check script minutes earlier.
- Tear down scratch DBs, volumes and containers in the same session, and
  verify with `docker ps -a | grep <slug>`.

---

## 11. `remove_action` without a fallback

A branding/feature plugin swaps another plugin's output handler at bind time
(e.g. `woocommerce_init`) and removes the original callback. The replacement
then checks "is my feature enabled?" and returns without printing anything.
When the toggle is off — or a per-object filter vetoes one item — the host
plugin's output disappears entirely.

- **Tell-tale:** transactional emails lose their header/footer (or another
  plugin's widget vanishes) only when your feature is disabled or filtered.
- **Fix:** check the option **before** touching the host plugin's hooks. When
  enabled, store the original callable and delegate to it per invocation when
  the replacement decides not to act. Never remove a callback you cannot
  restore for the current request.
- **Tests both branches:** `has_action()` assertions while disabled (the host
  handlers must still be registered) and a spy subclass that overrides the
  original methods for the veto branch (assert the delegated output and the
  recorded arguments). A green suite never exercises "feature off" unless you
  write that test.

---

## 12. PHP 8 type coercion on request arrays

`sanitize_title()`, `sanitize_key()`, `esc_url_raw()`, `sanitize_email()` and
`absint()` all assume a scalar. A crafted request (`?slug[]=x`) or decoded JSON
(`{"slug":[]}`) hands them an array and PHP 8 raises a `TypeError` — a fatal
in an admin handler. `sanitize_text_field()` masks the same input by returning
`''`, so the bug only shows up on the sanitizers that do not defend
themselves. `wp_unslash()` does not help: it returns arrays unchanged.

- **Tell-tale:** the UI form works but a hand-crafted POST fatals; or a
  settings/import handler throws `TypeError: sanitize_title(): Argument #1
  ($title) must be of type string, array given`.
- **Fix:** guard **every** request value before the sanitizer and cast:

  ```php
  $slug = isset( $_POST['slug'] ) && is_scalar( $_POST['slug'] )
      ? sanitize_title( wp_unslash( (string) $_POST['slug'] ) )
      : '';
  ```

  Apply the same guard to decoded JSON fields, nested settings
  (`settings.logo_url`), and anything passed to `esc_url_raw()` /
  `sanitize_email()` from an options array.

---

## 13. Entity-encoded script URLs

A validator that greps raw HTML for `javascript:` misses everything browsers
accept: `java&#115;cript:`, `&#106;avascript:`, `javascript&colon;`,
`java&#x09;script:`, and double-encoded `java&amp;#115;cript:`. Browsers decode
HTML entities in attribute values and ignore ASCII whitespace/control
characters before resolving the scheme, so every one of those is
`javascript:` by the time it matters.

- **Tell-tale:** the active-content validator rejects a literal
  `<script>` but accepts a stored template with an entity-encoded URL.
- **Fix:** scan every URL-bearing attribute value, decode entities repeatedly
  (`html_entity_decode(..., ENT_QUOTES | ENT_HTML5)`, loop until stable),
  strip `[\x00-\x20\x7f]`, lowercase, then prefix-check the scheme. Cover
  `href`, `src`, `srcset` (split on commas), `xlink:href`, `formaction`,
  `action`, `background`, `poster`, `data`, `dynsrc`, `lowsrc`. Reject
  `javascript:`, `vbscript:`, `data:text/html`, `data:application/xhtml` and
  `data:image/svg` (SVG can carry script); allow `data:image/png|jpeg|gif|webp`.
  Also catch parser quirks: `<img/onerror=` and `href="x"onclick=` are
  attributes to an HTML5 parser, so the handler pattern must allow `/`, `"`
  and `'` before `on`.
- **Test with a data provider** of literal, decimal-entity, hex-entity, named-
  entity, double-encoded and control-character payloads, plus a safe entity-
  encoded URL (`?a=1&amp;b=2`) and an inline PNG `data:` URI.

---

## 14. A bundled dependency phones home or loads a remote SDK

**Symptom.** The reviewer flags "calling files remotely" against the built
bundle, even though the plugin PHP has no remote calls. A single package import
drags in a universal player/provider registry that injects a third-party SDK
(Google Cast sender), sends beacons (`litix.io`, `time.akamai.com`), resolves
oEmbed previews (`noembed.com`), or fetches provider metadata
(`stream.<host>/metadata.json`).

**Root cause.** Importing the *root* entry of an aggregator package
(`react-player`, `video.js` provider builds, “all platforms” SDK wrappers)
includes every provider, including ones the app never uses. Tree shaking cannot
remove a runtime registry, and a dynamic import that esbuild inlines still
ships the code.

- **Tell-tale:** `grep -o -E 'https?://[^"'"'"' ]+'` on the built `dist/*.js`
  shows hosts the plugin does not document; PCP/reviewer quotes
  `gstatic.com/cv/js/sender/v1/cast_sender.js` or `noembed.com`.
- **Fix:** do not import the universal root. Implement the surface against
  local primitives — native `<video>/<audio>` plus a locally bundled codec
  library (e.g. `hls.js`) — or import only the specific per-provider subpath.
  Rebuild, then re-grep the bundle. Keep an allowlist of legitimate literals:
  W3C/SMPTE namespaces, license/source banners, library documentation links.
- **Also check:** `package.json` direct deps for player/analytics SDKs; the
  lockfile for `mux`, `cast`, `analytics`, `beacon` packages; any `<script src>`
  or `document.createElement('script')` in the source.
- **Test:** a build-output assertion in CI (or the release checklist) that fails
  when a non-allowlisted remote host appears in `assets/dist/`.

---

## 15. Credential auth authenticates but leaves the current user unset

**Symptom.** A valid assistant credential (or application-password-style
token) passes `permission_callback`, then the handler runs as user 0:
`get_current_user_id()` returns 0, consent/acknowledgment gates are skipped,
and `author => 0` queries are ignored by `WP_Query`, exposing every private
record on the site. The reviewer describes it as "credential authentication
can leave the current user unset".

**Root cause.** The permission callback validates the token and its owner's
capabilities but never adopts the owner as the request user. Every later call
that reads the *current* user (consent meta, document ownership, derived
attachment author) silently takes the anonymous path.

- **Fix:** after validating the token and confirming the issuing user holds
every required capability, call `wp_set_current_user( $owner_id )` — the same
semantics as an application password. Then treat user 0 as "no acting user":
  - list queries must return an empty set, never omit the author filter
    (`author => 0` is ignored by `WP_Query`);
  - per-object checks must fail closed for 0 rather than skip;
  - a system/CLI context may pass an explicit user ID instead of relying on the
    global.
- **Test:** issue a credential for an editor, `wp_set_current_user( 0 )`, call
  the permission callback with `Authorization: Bearer <token>`, and assert both
  `true` and `get_current_user_id() === $editor_id`. Add a second test that a
  private record is not listed for user 0.

---

## 16. Missing object-level authorization on attachment IDs

**Symptom.** A route or tool accepts an `attachment_id` (source image, mask,
reference, canvas layer) and reads or forwards it without checking that the
acting user may read that specific attachment. Private media can be sent to an
AI provider or composited into a new, publishable image.

**Root cause.** The permission callback authorizes the *caller* (capability)
but not the *target* (object). `user_can( $user, 'read' )` is a primitive cap
that says nothing about the object; attachments with status `inherit` map
`read_post` to `read`, while `private` attachments require
`read_private_posts`.

- **Fix:** one shared helper, e.g.
  `can_read_attachment( int $id, int $user ): bool` that verifies
  `'attachment' === get_post_type( $id )` and
  `user_can( $user, 'read_post', $id )`. Apply it to every ID that crosses a
  boundary: source image, mask, reference set, every raster layer before an
  export, and every tool argument. Make the service files self-contained
  (`require_once` the helper when the class is absent) so unit tests and Pro
  callers cannot load the service without the guard.
- **Do not** silently skip unreadable layers; return `403` naming the
  attachment so the client can explain it.
- **Also check derived/manifest reads:** any service that hashes or lists an
  attachment named in user-editable data must run the same check first. A
  canvas export that authorized `layers[]` but not `references[]` leaked
  private file SHA-256 hashes through its provenance manifest.
- **Test:** a private attachment owned by author A, acting as subscriber or a
  second author → `403` for transform, pipeline, import, canvas op and export,
  including a canvas document that only lists the private file in `references`.

---

## 17. PHP 8.4 implicit-nullable deprecations on activation

**Symptom.** On PHP 8.4, activation and page loads emit five deprecations:
`Implicitly marking parameter $request as nullable is deprecated, the explicit
nullable type must be used`. Reviewers report "the plugin has problems when it
is activated".

**Root cause.** `function f( WP_REST_Request $request = null )` — a typed
parameter with a `null` default but no `?`. PHP 8.4 deprecates the implicit
nullable. It is a compile-time deprecation, so it fires as soon as the file is
loaded (activation, every request).

- **Fix:** `?WP_REST_Request $request = null`. Sweep *all* typed parameters,
  not just REST: `WP_Post`, `WP_User`, `WP_Error`, `array`, `string`, `int`.
- **Verify:** `php:8.4-cli` lint over every shipped PHP file and fail on the
  word `Deprecated` (a plain `php -l` on 8.2/8.3 will not show it).
- **Related activation hygiene:** activation must print nothing; no DB tables
  without `dbDelta()`; no remote calls; assets only on the plugin's screens.

---

## 18. Unnecessary `wp-admin/includes/*` includes

**Symptom.** The reviewer quotes
`require_once ABSPATH . 'wp-admin/includes/file.php'` and notes the guarded
include is unnecessary because `wp_upload_bits()` is loaded during bootstrap.

**Root cause.** A cargo-culted guard for a core function that lives elsewhere:
`wp_upload_bits()` is in `wp-includes/functions.php`; `wp_handle_upload()` and
`wp_tempnam()` are the functions that actually need `file.php`.

- **Fix:** delete the `file.php` include wherever the only reason was
  `wp_upload_bits()`. Keep guarded includes that are genuinely needed:
  `wp-admin/includes/image.php` for `wp_generate_attachment_metadata()`,
  `media.php`/`file.php` for `media_handle_sideload()`.
- **Rule:** every `require_once ABSPATH . …` must name the function it enables
  in the adjacent comment, and that function must be defined in that file.

---

## 19. Outbound side effects that default to ON

**Symptom.** The reviewer flags "phoning home / collecting user data without
opt-in consent": a pipeline step (AI alt text, image captioning, remote
enrichment) runs automatically and sends data to a provider unless the caller
opts out. `default => true` in the REST arg, or
`! isset( $args['x'] ) || ! empty( $args['x'] )` in the service.

**Root cause.** The feature was convenient as an opt-out. Any step that
*transmits* data (AI provider, cloud API, telemetry) is consent-sensitive and
must be opt-in — the mirror image of bug class 9 (mutating output default-on).

- **Fix:** default the flag to `false` in the REST schema and the service;
  only call the remote tool when `! empty( $args['x'] )`. Carry over local
  fallbacks (e.g. the source attachment's existing alt text). Update every
  caller, including Pro batch jobs, and the readme.
- **Disclose:** add the step to `== External services ==` with what is sent,
  when, and the provider's terms/privacy links.
- **Test:** register a filter that records whether the remote seam ran, call
  the pipeline with no arguments, assert it did not run and no data was sent.

---

## 20. Dynamic gettext inside constant registries

**Symptom.** The reviewer quotes `__($recipe['label'], 'plugin-slug')`:
translators cannot see the string, so the `.pot` is missing every label.

**Root cause.** Labels live in a `const` array (not translatable at definition
time), so the author translates the variable at render time. `const` cannot
hold function calls, and the parser reads code without executing it.

- **Fix:** keep the `const` for ids/backends/flags, and add a `labels()` method
  returning literal `__( 'Label', 'plugin-slug' )` entries keyed by id. In the
  accessor, `$labels[ $id ] ?? $recipe['label']`.
- **Sweep:** `grep -rnE "(__|_e|_x|esc_html__|esc_attr__)\(\s*\$"` — no hits
  allowed in shipped PHP. Same rule for the text-domain argument.

---

## 21. Deterministic derivative path overwrites an existing file

**Symptom.** The reviewer notes the route "saves to a predictable destination
without checking ownership of an existing file" — an uploader can overwrite
another user's derived image.

**Root cause.** A derivative filename is built deterministically (source file
name + profile + variant, or source + transform) and handed to
`WP_Image_Editor::save( $filename )` or another raw writer. WordPress only
calls `wp_unique_filename()` when `save()` receives *no* filename; with an
explicit path it writes straight through, replacing whatever is there. Two
users exporting the same readable source collide on one path, while the first
derived attachment row keeps pointing at the overwritten bytes.

- **Fix:** resolve the extension, then pass the basename through
  `wp_unique_filename( $dir, $basename )` (what `wp_upload_bits()` does)
  before writing. Never trust a deterministic path alone, even when the
  source access check passed.
- **Sweep:** `grep -rn "->save(" addons/<slug>` for explicit filenames; every
  `wp_upload_bits()` call is already unique, raw editors and stream writers
  are not.
- **Test:** process the same source/profile/variant as two different users —
  assert distinct stored paths, distinct attachment authors, and that the
  first file's SHA-256 is unchanged. Also pre-create a file at a
  `convert_format()` destination and assert it is not overwritten.

---

## Where these belong in the pipeline

| Gate | Catches |
|---|---|
| `php -l`, PHPCS | syntax, escaping, prefixes, nonces |
| PHPUnit | conversions, sanitisation, storage contracts |
| Plugin Check | readme/header/packaging, direct AI providers, hidden files |
| **Real request QA (Docker + WP-CLI + browser)** | **all twenty-one classes above** |
| Multisite QA | per-site options, network writes, network-wide uninstall |
