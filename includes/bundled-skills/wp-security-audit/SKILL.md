---
type: Skill
name: wp-security-audit
description: "Audits WordPress plugin or theme PHP for common security mistakes — missing nonce or capability checks, input sanitization, output escaping, unslashing, SQL preparation, AJAX nopriv exposure, file/path traversal, unsafe redirects. Use for PR review, pre-release checks, \"is this secure\", or code touching $_GET / $_POST / $_REQUEST / $_COOKIE / $_FILES / $_SERVER, admin-ajax / admin-post, REST, options, user meta, DB queries, or uploads."
license: MIT
metadata:
  type: Skill
  author: Soczó Kristóf
  contact: "mailto:lonsdale201@hotmail.com"
  plugin: wordpress
  plugin-version-tested: 6.0 - 6.9
  php-min: "7.4"
  last-updated: "2026-04-28"
  source: "https://github.com/Lonsdale201/wp-agent-skills/tree/8684fef5b4c33bc0cd783f9fff7770b1f7f59c57/wordpress/wp-security-audit"
  source-license: MIT
---
# WordPress security audit

A defensive checklist-driven review for WP plugin and theme PHP. Goal:
catch the boring, repeatable mistakes that ship to production because no
one ran through the basics. This is **not** a substitute for a real
security review of cryptography, business logic, or third-party deps.

## When to use this skill

Trigger this skill when ANY of the following is true:

- The user asks for a security review, audit, or "is this safe".
- The diff or file under discussion contains: `$_GET`, `$_POST`,
  `$_REQUEST`, `$_COOKIE`, `$_FILES`, `$_SERVER`, `wp_unslash`,
  `wp_verify_nonce`, `check_admin_referer`, `current_user_can`,
  `add_action( 'wp_ajax`, `add_action( 'admin_post`,
  `register_rest_route`, `$wpdb->`, `update_option`, `update_user_meta`,
  `wp_redirect`, `wp_safe_redirect`, `file_get_contents`, `move_uploaded_file`.
- The user is preparing a plugin for release or wp.org submission.
- The user is reviewing a contributor's PR.

## How to run the audit

Work through the **Critical checks** below in order. For each finding:

1. State the file and line.
2. Name the issue using its conventional WP terminology
   (e.g. "missing nonce", "unescaped output", "broken access control").
3. Show the offending code (1–3 lines).
4. Show the fix.
5. Mark severity: **HIGH** (exploitable now), **MEDIUM** (exploitable under
   conditions), **LOW** (hardening / best practice).

Do NOT silently rewrite the file. Produce a report first; only edit if the
user asks you to apply fixes.

## Critical checks

### 1. Nonce verification on state-changing requests

Any handler that *writes* (saves option, updates meta, deletes a post,
sends an email, mutates anything) must verify a nonce.

- Forms: `wp_nonce_field( 'action_name', '_wpnonce' )` →
  `check_admin_referer( 'action_name' )` in handler.
- AJAX: `wp_create_nonce( 'action_name' )` → `check_ajax_referer( 'action_name', 'nonce' )`.
- REST: rely on cookie auth + the built-in `_wpnonce` (`wp-api` nonce) for
  logged-in routes; for `permission_callback` use a real capability check.

**Common mistake:** verifying the nonce inside an `if` whose `else` branch
still does the write. The nonce check must short-circuit.

### 2. Capability checks (authorization)

Authentication ≠ authorization. A logged-in subscriber is still a user.

- Admin actions: `current_user_can( 'manage_options' )` or a more
  specific capability (`edit_posts`, `edit_post` with object ID,
  `manage_woocommerce` etc.).
- Object-level actions MUST pass the object ID:
  `current_user_can( 'edit_post', $post_id )` — the ID-less form is wrong.
- REST `permission_callback` must NEVER be `__return_true` for
  state-changing routes. Returning `true` unconditionally is the #1 plugin
  vulnerability pattern on wp.org.
- **Authorize the target, not just the caller.** Every ID in the request — body,
  query, or nested payload — is an authorization input. A capability check says
  the caller may use the endpoint; it does not say the caller may use
  `attachment_id` / `post_id` / `order_id`. Check the object before reading or
  forwarding it:

  ```php
  if ( ! user_can( get_current_user_id(), 'read_post', $attachment_id ) ) {
      return new WP_Error( 'forbidden', __( 'Forbidden.', 'myplugin' ), array( 'status' => 403 ) );
  }
  ```

  Attachments are the usual miss: `read_post` maps public/inherit files to
  `read`, but a private attachment requires `read_private_posts`, so
  `user_can( $user, 'read' )` never proves access to a specific file. Sweep
  every source image, mask, reference, layer and tool argument, and validate
  **all** layers before a composite/export, not only the visible ones.
- **Token/application-password auth must adopt the issuing user.** Validating a
  bearer token and returning `true` leaves `get_current_user_id()` at 0, so
  ownership/consent gates take the anonymous path and `'author' => 0` queries
  are ignored by `WP_Query` (exposing every private record). After validating
  the token and the owner's capabilities, call `wp_set_current_user( $owner )`.
  Treat user 0 as "no acting user" and fail closed; accept only
  `Authorization: Bearer <token>`.

### 3. Input: unslash → sanitize → validate

WordPress magically slashes superglobals. The pipeline is fixed:

```php
$raw      = isset( $_POST['email'] ) ? wp_unslash( $_POST['email'] ) : '';
$email    = sanitize_email( $raw );
if ( ! is_email( $email ) ) { /* reject */ }
```

- Missing `wp_unslash` before sanitization → escaped quotes leak through.
- Wrong sanitizer for the data type. Map by intent:
  - text field: `sanitize_text_field`
  - textarea: `sanitize_textarea_field`
  - email: `sanitize_email`
  - URL: `esc_url_raw` (storage) / `esc_url` (output)
  - key/slug: `sanitize_key`, `sanitize_title`
  - integer: `absint` or `(int)` with range check
  - HTML allowed: `wp_kses_post` or `wp_kses` with explicit allowlist
  - file path: `sanitize_file_name` + `realpath` containment check
- Never trust `$_SERVER['HTTP_*']` headers without sanitizing; they're
  attacker-controlled.
- **PHP 8: sanitizers reject arrays.** `sanitize_title()`, `sanitize_key()`,
  `esc_url_raw()`, `sanitize_email()` and `absint()` throw a `TypeError` when a
  superglobal arrives as an array (`?slug[]=x`), while `sanitize_text_field()`
  returns `''` and hides the same input. Guard before sanitizing:

  ```php
  $slug = isset( $_POST['slug'] ) && is_scalar( $_POST['slug'] )
      ? sanitize_title( wp_unslash( (string) $_POST['slug'] ) )
      : '';
  ```

  Apply the same guard to decoded JSON fields and nested settings arrays.
- **`json_decode()` is not sanitisation.** It only validates JSON syntax. Bound
  the payload size, check `json_last_error()`, type-check every field, then
  sanitize the decoded values before storage. A handler that lifts KSES to
  store legitimate markup (`kses_remove_filters()` / `kses_init_filters()`)
  must validate the markup first and restore KSES in a `finally` block.
- **Entity-encoded URLs bypass naive scheme checks.** Browsers decode HTML
  entities and ignore ASCII whitespace/control characters before resolving a
  URL, so `java&#115;cript:`, `&#106;avascript:`, `javascript&colon;` and
  `java&#x09;script:` all resolve to `javascript:`. Decode attribute values
  repeatedly (`html_entity_decode(..., ENT_QUOTES | ENT_HTML5)`), strip
  `[\x00-\x20\x7f]`, then check the scheme. Cover `href`, `src`, `srcset`,
  `xlink:href`, `formaction`, `action`, `background`, `poster`, `data`,
  `dynsrc`, `lowsrc`; reject `data:image/svg`. HTML5 also treats
  `<img/onerror=` and `href="x"onclick=` as attributes — allow `/`, `"` and
  `'` before `on` in the handler pattern.

### 4. Output escaping (XSS)

Escape **at the point of output**, in the right context:

- HTML body: `esc_html( $x )`
- HTML attribute: `esc_attr( $x )`
- URL in `href`/`src`: `esc_url( $x )`
- Inside `<script>` JSON: `wp_json_encode( $x )`, never raw concatenation
- Translated strings with placeholders: escape the **template** AND
  the **substituted value** separately. `esc_html__()` only escapes
  the static template; `printf( esc_html__( '%s', 'td' ), $name )` is
  XSS if `$name` contains markup. Correct form:
  `printf( esc_html__( 'Hello, %s', 'td' ), esc_html( $name ) )`.
- Already-HTML content (post content): `wp_kses_post( $x )`

`echo $foo;` where `$foo` came from input or DB without escaping → XSS.
This is the most common finding in plugin audits.

### 4a. Choose the sanitiser by the *sink*, not only the data type

`wp_kses_post()` is an **HTML output escaper**. It is the wrong tool when the
destination is a file, a markdown document, a plain-text store, a CSV cell or an
email *header*, because kses entity-encodes `& < > " '` in text nodes and that
encoding is then persisted:

| Sink | Correct sanitiser |
|---|---|
| HTML rendered to a browser | `wp_kses_post()` / `esc_html()` |
| Markdown written to disk | strip tags, then restore `& < > " '` |
| Plain text / CSV cell | `sanitize_text_field()` (no entity encoding) |
| HTML email body | `wp_kses_post()` — correct here |

The failure mode is silent and compounding. A bare `&` is stored as `&amp;`; the
next write of the same content turns that into `&amp;amp;`. Reading the value
back through a browser *looks* correct, so it survives review — the bug is only
visible in the stored file.

If you must run kses before storing verbatim text, invert **exactly** the five
entities it introduces, in a single non-recursive pass:

```php
$clean  = wp_kses_post( (string) $raw );
$stored = strtr(
    $clean,
    array(
        '&amp;'  => '&',
        '&lt;'   => '<',
        '&gt;'   => '>',
        '&quot;' => '"',
        '&#039;' => "'",
        '&#39;'  => "'",
    )
);
```

Never use recursive `html_entity_decode()` here: a recursive decode turns a
stored `&amp;lt;script&amp;gt;` back into a live tag. `strtr()` with an array
does **not** re-scan its own replacements, which is exactly what makes it the
correct inverse of the encode. Add an **idempotency test** — write the same
payload two or three times and assert the stored value is byte-identical each
time. That test is the only thing that catches the compounding case.

### 5. SQL: always prepare

```php
// WRONG
$wpdb->get_results( "SELECT * FROM x WHERE id = $id" );

// RIGHT
$wpdb->get_results( $wpdb->prepare( "SELECT * FROM x WHERE id = %d", $id ) );
```

- `%d` integers, `%f` floats, `%s` strings, `%i` **identifiers**
  (table/column names, WP 6.2+ — backtick-escaped by `prepare()`):
  `$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id )`.
  On hosts older than WP 6.2 `%i` does not exist — there, table/column
  names CANNOT be parameterized: use only internal constants (never user
  input) and validate against an allowlist before interpolating. `%i`
  does not cover SQL keywords — an `ORDER BY` direction must come from a
  fixed `ASC`/`DESC` allowlist. Passing the identifier as a `prepare()`
  argument also clears the PCP `UnescapedDBParameter` and WPCS
  `InterpolatedNotPrepared` static warnings.
- `LIKE` needs `$wpdb->esc_like()` BEFORE `prepare()`:
  `$like = '%' . $wpdb->esc_like( $term ) . '%';`
- Prefer WP_Query / get_posts / get_users over raw SQL where possible.

### 6. AJAX endpoints

Two hooks, two meanings — confuse them and you ship a vulnerability:

- `wp_ajax_{action}` — fires only for **logged-in** users.
- `wp_ajax_nopriv_{action}` — fires for **logged-out** users.

Rules:
- Register `nopriv` ONLY if the feature is genuinely meant for guests
  (e.g. public search, login form). Never copy-paste both registrations
  "to be safe".
- Both handlers still need `check_ajax_referer()`.
- The `nopriv` handler must NOT perform actions that only logged-in users
  should do (saving prefs, accessing other users' data, etc.).
- End with `wp_send_json_success` / `wp_send_json_error`, not `echo` + `die`.

### 7. admin-post and form handlers

`admin_post_{action}` and `admin_post_nopriv_{action}` follow the same
rules as AJAX. Plus: redirect with `wp_safe_redirect()` + `exit;`. Never
redirect with `wp_redirect( $_GET['redirect_to'] )` without validating
against an allowlist — that's an open-redirect.

### 8. REST API routes

```php
register_rest_route( 'myplugin/v1', '/save', [
    'methods'             => 'POST',
    'callback'            => 'myplugin_save',
    'permission_callback' => function () {
        return current_user_can( 'manage_options' );
    },
    'args' => [
        'id' => [
            'required'          => true,
            'validate_callback' => 'is_numeric',
            'sanitize_callback' => 'absint',
        ],
    ],
] );
```

Findings to flag:
- `permission_callback` missing, or `__return_true` on a non-public route.
- No `args` schema — input is unsanitized.
- Returning raw DB rows including sensitive columns (`user_pass`,
  `user_activation_key`, private meta).

### 9. File operations

- Uploads: validate MIME via `wp_check_filetype_and_ext()`, store via
  `wp_handle_upload()`, never trust the client-provided extension or MIME.
- Path joins with user input: after building, `realpath()` and check the
  result starts with the intended base dir. Otherwise: path traversal.
- Never `include` / `require` a path containing user input.

### 10. Secrets and information disclosure

- No API keys or DB credentials in the plugin source. Use options or
  constants in `wp-config.php`.
- `WP_DEBUG_DISPLAY` should be off in prod; flag any `var_dump`,
  `print_r`, `error_log( $sensitive )` left in handlers.
- Don't leak stack traces, full SQL, or user enumeration via error
  messages ("user not found" vs "wrong password" — pick one).
- **Files a plugin writes under `uploads/` are public regardless of `.htaccess`.**
  Where nginx serves static files directly (Cloudways), the `Deny from all`
  `.htaccess` plugins drop beside their data is never read: a knowledge bundle,
  JSON record or CSV export under `wp-content/uploads/…` is downloadable anonymously.
  `curl` the file to verify. Sensitive plugin data must live outside the webroot
  (or behind a web-server rule you control); a `deny` file is not a control.
- **Anonymous REST route discovery leaks too.** `GET /wp-json/` returns the full
  namespace map, and plugin routes may be public (`mcp-ai/v1/assistants`, `sse`).
  If the site is private, gate anonymous REST (401) rather than trusting each
  route's `permission_callback` alone.

### 11. Redirects

- Use `wp_safe_redirect()` for any URL that may be influenced by input.
- Always `exit;` after a redirect — execution continues otherwise.

### 12. Cron and background jobs

- `wp_schedule_event` callbacks run with no current user. If the job
  performs privileged work, do not trust any "stored intent" without
  re-validating; treat persisted user input as untrusted.

## What this skill does NOT cover

- Cryptographic correctness (key derivation, signing schemes).
- Business-logic flaws (race conditions, IDOR beyond capability checks).
- Third-party library CVEs — run `composer audit` separately.
- Frontend JS XSS — different skill.
- Server / hosting hardening (file perms, disable_functions, etc.).
- Object injection, SSRF, CSRF on GET, mass assignment, file include,
  mail/zip injection, timing comparison, TOCTOU races — these are
  covered by **`wp-security-deep`**. Run it after this one.
- Hardcoded credentials, weak randomness for tokens, password
  storage, cookie flags, secrets in logs — covered by
  **`wp-security-secrets`**. Run it whenever auth or third-party
  integrations are in scope.

State this scope explicitly in the report. If the reviewed code
clearly falls into one of the deeper categories above, recommend the
appropriate skill in the report's footer.

## Report format

```
# Security audit: <plugin name>
Scope: <files reviewed>
Date: <YYYY-MM-DD>

## HIGH
1. <file>:<line> — <issue>
   <code>
   Fix: <code>

## MEDIUM
...

## LOW / Hardening
...

## Out of scope
- <thing not checked>
```

## References

- Detailed examples of each finding type, before/after: `reference.md`
- Real-world snippets with the fix applied: `examples/`
- WordPress core: [Plugin Security Handbook](https://developer.wordpress.org/plugins/security/)
- Capability map: [Roles and Capabilities](https://wordpress.org/documentation/article/roles-and-capabilities/)

## Settings that must never be blanket-enabled

A plugin security settings page invites "turn everything on". Several controls
invert behaviour or lock users out:

- **Sandbox / dry-run mode** — every tool silently becomes a no-op.
- **HITL approval for write tools** — blocks all unattended automation.
- **An empty IP allowlist** — locks out every visitor the moment it is
  enabled. Only enable it with real addresses present.
- **Require-login / minimum-capability gates** — break public chat and
  storefront surfaces.
- **HSTS** — a one-way browser commitment. Confirm every subdomain is HTTPS
  first, and note that code gated on `is_ssl()` will not emit the header
  behind a reverse proxy; set it at the edge instead.
- **CSP `frame-ancestors 'none'`** — blocks same-origin framing too and breaks
  page-builder previews. Prefer `'self'`.

After enabling, verify in this order: front end, `wp-login.php`, the REST
index, and one authenticated API call. Keep a settings snapshot so rollback is
a restore, not a memory exercise.

Also check whether the plugin audits its own provider keys: a key-store report
may cover only a fixed subset, leaving working credentials unaudited. Treat
database access as key access unless encryption at rest is proven.
