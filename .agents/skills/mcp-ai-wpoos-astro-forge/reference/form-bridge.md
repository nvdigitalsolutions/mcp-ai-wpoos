<!-- Split out of ../SKILL.md on 2026-11-17. Content unchanged; moved here
     so the main skill stays under Zed's ~100 KB load limit. -->

## Proposal 114 §3.9 — form bridge P7 (shipped 2026-11-05)

Forms integrate like WooCommerce: **content at build time, behavior proxied
through WordPress.**

- **Render half (the forge):** `sanitize.ts` gains the form allowlist —
  `form`/`label`/`input`/`textarea`/`select`/`option`/`optgroup`/`button`/
  `fieldset`/`legend` + functional attributes only (`action`/`method`/
  `on*`/`formaction`/`style` are never allowed; `javascript:` `value`s die in
  transformTags) — `SANITIZE_VERSION = 2`. `semantic.ts` gains the `form`
  section kind + `FormInfo` (kind search|submit|cta, handler, formId,
  formName, postId, fields, submitLabel): forms are extracted FIRST, before
  the builder-section pipeline, from the top-level nodes; search forms = one
  search-ish input (`type=search` / name s|search|query|q / `role=search` /
  the profile's `forms.searchForms` names) or a hidden-ID carrier
  (`form_id` → elementor, `_jet_engine_booking_form_id` → jetformbuilder,
  `_wpcf7` → wpcf7; `post_id`/`__queried_post_id` → postId); no resolvable ID
  → `cta` (title/links band, dropped when empty — never a dead endpoint).
  `classifyHtml(html, options)` — the no-forms path is byte-identical to
  pre-P7 (all 297 unit tests pin it). `Form.astro` (pure Astro, NO islands):
  search → GET `/search/?q=`; submit → POST to `{NVOOS_FORGE_FORMS_ENDPOINT ||
  manifest.forms.endpoint}/forms/submit` with hidden `form`/`post_id?`/
  `honeypot`/`timestamp`/`_redirect` + delegated fetch enhancement (Astro
  hoists + dedupes identical bundled scripts); the no-JS floor is the
  ordinary form POST + `?form=ok|error` status script. `search.astro`
  prefills + auto-runs from `?q=`.
- **Config:** `types.ts` `ForgeForms` (endpoint/origin/searchForms) on
  `SiteProfile` + `ForgeManifest`; scaffold emits `manifest.forms` (endpoint
  defaults to `<profile.url>/wp-json/nvoos-forge/v1`) and `.env.example`
  (`NVOOS_FORGE_FORMS_ENDPOINT`, `NVOOS_FORGE_FORMS_ORIGIN`).
- **Behavior half (`plugins/nvoos-forge-bridge` 0.2.0):**
  `includes/rest/class-nvoos-forge-bridge-forms.php` — one public route
  `POST /nvoos-forge/v1/forms/submit` (permission `__return_true` — public
  by design; the gates are CSRF/abuse controls, NOT authorization — see the
  invariants below): disabled→404; origin allowlist (Origin header,
  Referer fallback, normalized via `Settings::normalize_origin`)→403;
  per-IP rate limit (transient, 5/10min)→429; honeypot non-empty or
  timestamp outside ±2h (JSON path; optional on the no-JS form-encoded
  floor)→silent 200 discard; optional Turnstile with `action`=
  `nvoos_forge_form` + hostname pinned to the allowlisted origin (fails
  closed on network errors); server-side `sanitize_textarea_field` on every
  field (count/length caps). The **profile must not set a different action**:
  `forms.turnstile.action` other than `nvoos_forge_form` is refused at scaffold
  time (`scaffold.ts`) because the bridge rejects any token whose action differs
  — omit `action` and the scaffold defaults it to `nvoos_forge_form`. Dispatch
  ladder: JFB (`jet_fb_handler()->
  process_form()` driven through the `_jet_engine_booking_form_id` +
  `_jet_engine_refer` `$_POST` carriers, `is_ajax = true` for the JSON
  response; form-id resolution via the `jet-form-builder` CPT) → Elementor
  Pro (`ElementorPro\Modules\Forms\Classes\Ajax_Handler::ajax_send_form()`
  with the admin-ajax contract emulated in-process: `action`/`form_id`/
  `post_id`/`queried_id`/`form_fields` + a fresh `wp_create_nonce(
  'elementor_pro_forms')`; form existence via a bounded `_elementor_data`
  LIKE) → typed 404 `nvoos_forge_form_not_found` / 501
  `nvoos_forge_no_form_handler`. Both native dispatches are wrapped in
  `capture_json()`: it filters `wp_doing_ajax` true (otherwise `wp_send_json`
  calls `die` directly and no die-handler filter runs), swaps
  `wp_die_ajax_handler`/`wp_die_json_handler` for a sentinel thrower, and
  buffers the echoed JSON (both `{status,…}` JFB and `{success,data}` shapes
  map into the envelope `{ok,message,errors?}`). Version-drift seams: `nvoos_forge_bridge_forms_
  jfb_available|elementor_available` (bool filters) + `…_jfb_dispatch|
  elementor_dispatch` (return an envelope array or WP_Error to pin a
  specific plugin release; null = native). Audit seam: the
  `nvoos_forge_bridge_form_submission` action (accepted|rejected). No-JS
  floor: form-encoded bodies redirect (302) to the allowlisted `_redirect`
  with `?form=ok|error` (open-redirect guarded). Settings: `OPTION_FORMS_*`
  (enabled, origins textarea, captcha provider/site key/secret) + UI
  section + `option_keys()` + redacted health fields.
- **Security invariants (0.3.1, do not regress):** only `post_status = publish`
  + empty `post_password` forms resolve (JFB by ID and title; Elementor
  `_elementor_data` lookup joins `wp_posts`); non-public forms return the same
  404 as missing ones (no draft enumeration). The rate-limit IP is
  `REMOTE_ADDR` unless the direct peer is in the
  `nvoos_forge_bridge_trusted_proxies` filter, then the rightmost untrusted
  hop. The route is public by design, so the origin allowlist is a CSRF gate,
  never authorization. A submitted field can never re-target the dispatch:
  JFB's routing carriers (`_jet_engine_booking_form_id` / `_jet_engine_refer`)
  are stripped from the fields and re-asserted last.
- **Tests:** forge — sanitizer form allowlist + XSS vectors, semantic form
  classification (search/submit/cta/JFB/CF7/postId/options), scaffold forms
  emission, e2e fixture forms (xss-trap search+Elementor form, contact JFB
  form) asserting the rebuilt `action`es + honeypot + no carrier/vector
  leaks. Bridge — `tests/test-forms.php` zero-HTTP: origin/rate/spam gates,
  404/501/400/429 contracts, both dispatch seams + sanitization capture,
  captcha via intercepted `pre_http_request`, no-JS 302 + open-redirect
  guard.
- **Gotchas (each cost a fix 2026-11-05, P7):** the generated project's
  frontmatter context cannot resolve DOM type NAMES (`HTMLInputTypeAttribute`
  → ts(2304)) — cast input `type` to a literal union instead; `is:inline`
  scripts are PLAIN JS — TS assertions (`as unknown as`) fail the check
  (ts(8016)); a type error in one template file makes `astro check` emit
  cascading ts(7027) "unreachable code" noise on unrelated inline scripts —
  fix the root error, not the warnings; `nvoos.json` has no `forms` key on
  form-less profiles — read it through an explicit cast shape; `--overwrite`
  re-scaffold wipes `node_modules` (reinstall); `classifyHtml` must split
  forms from the TOP-LEVEL nodes in document order or non-form content
  re-renders forms twice; the JFB `form_id` carrier is a hidden INPUT NAME
  (`_jet_engine_booking_form_id`), Elementor's is `form_id` + `post_id`
  hidden inputs — no `data-*` surface needed; bridge PHPUnit needs the
  Docker `oos-wp` env (wp-tests-config targets the compose network) — phpcs
  + `php -l` run anywhere, PHPUnit does not.

## Live dispatch — the two contract bugs (bridge 0.3.3–0.3.4 + Form.astro, 2026-11-24)

Wiring the ECA enquiry bands end to end proved the bridge is only as good as the
**pair** of contracts it sits between. Both halves were wrong at once, and each one
alone produced the same opaque symptom.

### Symptom

`POST /wp-json/nvoos-forge/v1/forms/submit` → HTTP **200** with
`{"ok":false,"message":"Your submission failed because the form is invalid.","errors":[]}`,
and **no** row in Elementor → Submissions. A 200 means a native handler ran and
rejected the submission — it is never the route/gate layer (that answers 404/403/429).

### Bug 1 — the wrong ajax action (bridge)

Elementor Pro gates every classic-form dispatch on its own action, not a nonce:

```php
// elementor-pro/modules/forms/classes/ajax-handler.php
public static function is_form_submitted() {
    // PHPCS - No nonce is required, all visitors may send the form.
    return wp_doing_ajax() && isset( $_POST['action'] )
        && 'elementor_pro_forms_send_form' === $_POST['action'];
}
```

The bridge forced `wp_doing_ajax()` true but set
`$_POST['action'] = 'elementor_pro_forms'` — the **nonce** action. The strings
differ by `_send_form`, so `is_form_submitted()` was false on every dispatch.
Sending a valid `_nonce` changes nothing (the handler never verifies one; a bogus
or empty `_nonce` still succeeds natively).

Fixed by `Forms::elementor_request()` — one method that builds the whole ajax
request, unit-tested on the exact action string.

### Bug 2 — the page never sent `post_id` (component)

With the bridge fixed, the **browser** still failed while the identical curl
payload succeeded. Elementor resolves the widget through the document:

```php
$document = Plugin::$instance->documents->get( (int) $_POST['post_id'] );
$this->instance = $this->find_element_recursive( $document->get_elements_data(), $form_id );
```

The forged form renders the hidden `post_id` carrier (it is in the source markup)
and the bridge's `elementor_has_form()` deliberately searches **all** posts — so the
render was found, `post_id` 0 was handed to the handler, `documents->get(0)` returned
null, and the same "form is invalid" came back. `Form.astro` had been skipping
`post_id` with the other reserved keys when collecting fields. It now reads the
hidden carrier into the payload; `tests/forms.test.ts` pins it.

`queried_id`, `referrer` and `referer_title` are **not** required — native
submissions succeed with none of them.

Bridge **0.3.4** makes it self-describing: an Elementor submission with `post_id`
0 answers `400 nvoos_forge_form_post_id_required` instead of being forwarded to a
guaranteed rejection.

### JetFormBuilder is different

`Jet_Form_Builder\Form_Handler::process_form()` has **no** action guard: it needs
`$_POST[ $form_key ]` (`_jet_engine_booking_form_id`) and
`$_POST[ $refer_key ]` (`_jet_engine_refer`), or it answers `{status:'failed', reload:true}`.
It reads `$_POST['form_fields']` as a **nested map**, which PHP's own POST parsing
produces from `form_fields[name]` keys — a JSON body never does, so
`Forms::bracket_fields()` rebuilds it while keeping the flat keys for
`jet_fb_context()->update_request()`.

### Diagnostic ladder (in this order)

1. `GET /wp-json/nvoos-forge/v1/health` → `formsEnabled`, `formsConfigured`,
   `formsOriginsCount`.
2. The submitting origin is in Settings → Forge Bridge → Static origins (exact
   `scheme://host[:port]`, no trailing slash).
3. Submit **in a browser** from the forged origin and read `.ds-form-status`. A curl
   that passes while the page fails means the component's payload (bug 2 class).
4. `POST …/forms/submit` with the page's own body + an `Origin` header:
   `404 form_not_found` = neither handler resolved the identifier;
   200 `ok:false` = a native handler ran and rejected it (bug 1 class).
5. Submit the **real** WP form and read the `admin-ajax.php` response
   (`{"success":true,"data":{"message":"Your submission was successful."}}`).
   If the source fails too, the site is the problem, not the bridge.
6. To read a handler's own source/state on a live site, install a throwaway probe
   plugin with a token-gated REST route (`ReflectionClass::getFileName()` +
   `file_get_contents()`) — 5 upload cycles of guessing is slower than one probe.
   Delete it afterwards.

### Operational notes (learned the hard way)

- **Package the bridge with `bin/build-nvoos-forge-bridge.py`**, never a hand-rolled
  zip: `plugins/nvoos-forge-bridge/.distignore` excludes the dev `vendor/`, and the
  builder emits the 16-file shipping shape. A 17.7 MB zip that includes
  `vendor/wp-phpunit` extracts into a `tmp-…` wrapper directory that WordPress then
  cannot activate ("Plugin file does not exist."); re-uploading the clean zip on top
  fixes the stale row and leaves the correct `nvoos-forge-bridge/` path.
- **Replacing the bridge re-activates it** via "Replace current with uploaded" —
  always re-check `/health` for the new `pluginVersion` before testing a fix, and
  never ship two different artefacts under one version.
- **Elementor submissions are a CPT the admin list paginates** ("All (n)"); a test
  form's rows land there and are worth trashing after verification. The bulk-action
  combobox is a React control — `select.value = …` does not register; use the real
  select or the row action.

### The two commands that own this contract (2026-11-24)

Both halves of the triangle are now checkable without a human clicking a form:

- **`verify` → the `forms` gate** (on by default; runs inside `--minimal`, so it
  is CI-blockable). Reads the BUILT pages and judges what a browser or a no-JS
  visitor would actually use: does a `data-section="form"` band render a form,
  does it have ≥1 fillable field (not just carriers), does the action sit at the
  configured endpoint, and can an Elementor carrier resolve (`post_id` present and
  non-zero). A band with no form is a FAIL when the profile declares `forms`, and
  the documented degrade-to-contacts behaviour when it does not. Logic lives in
  `lib/forms-gate.ts` (pure, unit-tested) so the policy is reviewable.
- **`forge forms check <profile> --target <dir> [--send] [--origin <url>] [--json]`**
  — the LIVE half. Default is read-only: resolves the endpoint from the profile,
  re-runs the contract over `dist/`, then GETs `/health` and reports the plugin
  version plus the two blockers that make every submission fail silently
  (submissions disabled, empty origin allowlist). `--send` posts ONE probe with
  `forge-probe@example.invalid` and reports the typed reply — the only way to
  answer "does the native handler accept it". The probe prefers the front page's
  form and is opt-in precisely because it creates a real record and may send real
  mail. `lib/forms-check.ts` holds the fetch/envelope mapping (both the bridge
  `{ok,message,errors}` and WP_Error shapes).

**CI now type-checks the flagship preset.** `tests/forge-e2e.test.ts` →
*forge e2e — eca preset scaffold* scaffolds `--preset eca` against the hermetic WP
fixture (which serves `wp/v2/mcp_ai_eca`, added for this) and runs
`npm run check`. The ECA preset shipped 12 `astro check` errors because no job had
ever scaffolded it — `eca-scaffold.test.ts` only asserts generated strings and
`test:e2e` only checked the default template. Any new preset needs the same gate.

## The ladder is shared code now (Proposal 171, 2026-11-30)

The Forge Bridge and the Astro Bridge used to carry their own ~320-line copies
of the same gate ladder and had drifted in six places. Since 1.2.26 the ladder
is **`lib/forms-core`** (MIT, `Nvoos\FormsCore`): `IngressConfig`,
`RequestSnapshot`, `Verdict`, `FieldNormalizer`, `Fingerprint`, four ports
(`CaptchaTransport`, `Clock`, `IdempotencyStore`, `RateLimitStore`) and the
`Origin` / `ProxyTrust` / `RateLimit` / `Honeypot` / `Timestamp` / `Cap` /
`Captcha` / `Idempotency` / `Redirect` gates over `GateLadder`.

- **The Forge Bridge bundles it** into the forged artefact, so a site deployed
  with `forms.delivery: bridge` gets the free ladder with no per-site code. The
  free bridge also gained **idempotency** (`Idempotency-Key` quoted or bare, or
  an `idempotency_key` field; a reused key with a different fingerprint is a
  **422**) and a **256 KB body cap**.
- **The Astro Bridge consumes it** through its own adapter and owns the storage
  side (a private `nvoos_submission` CPT), per Proposal 171 D-3 (storage is
  host-owned, the bridge is never a second inbox).
- **Verdict equality is the CI oracle.** `bin/render-verdict-matrix.php` asserts
  both controllers against `lib/forms-core/tests/fixtures/verdicts.php`. A gate
  change therefore belongs in the fixture **and** both adapters in one commit,
  or the parity test fails on purpose.
- **Forwarding headers are untrusted by default.** A client IP may only come
  from `X-Nvoos-Client-IP` / `X-Forwarded-For` when `REMOTE_ADDR` is a configured
  trusted proxy (`nvoos_forge_bridge_trusted_proxies` /
  `nvoos_astro_bridge_trusted_proxies`); the chain is walked right-to-left and a
  malformed hop falls back to the peer. `Sec-Fetch-Site: cross-site` is rejected,
  and a `429` carries `Retry-After` plus the IETF `RateLimit` fields.
- **Security is never the paid difference** (D-7): the ladder is byte-identical
  in both products, and `check-wporg-compliance.php` keeps licence machinery out
  of the free artifact.

## Wiring a JetFormBuilder form (2026-12-09)

The bridge resolves `forms.form` as a **numeric post ID** or a **form title**
(`resolve_jfb_form_id()`), then runs JetFormBuilder's native handler so the
form's own actions — email, redirect, webhook — fire exactly as they do on
WordPress. Two things must be true or the dispatch fails in ways the error
message does not explain.

1. **The form must exist and be published** (`jet-form-builder`, status
   `publish`). A `forms.form` copied from an earlier profile can name a form
   that was never created — check `wp post list --post_type=jet-form-builder`
   before blaming the bridge.
2. **JFB ≥ 3.6 verifies a WP nonce** (`modules/security/wp-nonce`), and the
   bridge issues its request server-side, so it has no nonce to send. The
   failure is a **200 with `ok:false` and `"Invalid nonce"`**, not a 4xx — read
   the body, not the status. Set the form's `_jf_args` meta to hide the nonce
   for that form only:

   ```bash
   wp post meta update <form_id> _jf_args '{"load_nonce":"hide"}'
   ```

   `is_use_nonce()` is `load_nonce === 'render'`, so `hide` skips the check.
   This does not weaken the surface: the bridged form is never rendered on the
   CMS, and the bridge still enforces the origin allowlist, the per-IP rate
   limit and the honeypot/timestamp ladder. Never disable it site-wide.

Actions live in the `_jf_actions` **JSON string** meta, one entry per action:

```php
array( array(
  'type'          => 'send_email',
  'id'            => 1,                      // REQUIRED — see below
  'is_execute'    => true,
  'conditions'    => array(),
  'events'        => array(),
  'provideEvents' => array(),
  'settings'      => array( 'send_email' => array(
     'mail_to'          => 'custom',          // or admin | form
     'custom_email'     => 'inbox@example.com',
     'reply_to'         => 'form',
     'reply_from_field' => 'email',           // so replies reach the customer
     'subject'          => 'New enquiry',
     'content_type'     => 'text/html',
     'content'          => '<p>%name%</p><p>%email%</p><p>%message%</p>',
  ) ),
) );
```

Macros are **`%field_name%`** (not `{field}`). Field blocks are prefixed
`jet-forms/` (`jet-forms/form-block`, `jet-forms/text-field` with
`"field_type":"email"`, `jet-forms/textarea-field`, `jet-forms/submit-field`).

**Prove both transports, not just one.** The enhanced path posts JSON and
returns `{"ok":true}`; the no-JS path posts multipart and answers `302` to
`_redirect` with `?form=ok`. `fetch()` follows that redirect by default, so a
"200 with an HTML body" is a success wearing the page as a costume — re-run
with `redirect: 'manual'` before concluding anything.

One live form submission costs one real email. Test once, then stop.

### `id` is load-bearing once the form is dispatched

The handler keys its action, condition and event maps on `$form_action['id']`
(`save_form_action()` reads it unconditionally). A script that writes
`_jf_actions` without it still *looks* right — `get_actions()` returns the
entry, `count()` is 1 — but `save_action()` stores everything under a `null`
key, and the form can fail with the generic "there was an error trying to
submit form" while the PHP log only carries
`Undefined array key "id" in …/includes/actions/action-handler.php`.

Read an editor-created form on the same install and copy its shape rather than
inventing it: every one of them carries `id`, `conditions`, `events` and
`provideEvents`.

## Cross-origin referrers (the failure that looks like a broken form)

**Symptom.** Every submission answers `200 {"ok":false, …"There was an error
trying to submit form. Please try again later."}` with `errors: []`, while the
bridge's own gates are provably fine (a rogue `Origin` still gets
`403 nvoos_forge_bad_origin`, a bad token still gets `403 captcha_failed`).

**Cause.** JetFormBuilder stores the submitted page through
`set_referrer()` → `esc_url_raw()` → `wp_validate_redirect($refer)`. That last
call **blanks any host that is not the installation's own**. A forged site is
served from a different origin by design, so `$handler->refer` is `''` and
`process_form()` short-circuits on `if ( ! $this->form_id || ! $this->refer )`
— before `jet-form-builder/form-handler/before-send` fires and before a single
action runs. Nothing in the bridge's own audit trail looks wrong, because the
bridge did its job.

**Fix.** Bridge 0.6.2 adds the hosts from the operator's existing
`forms_origins` allowlist to `allowed_redirect_hosts` for the duration of the
dispatch, and removes the filter in a `finally`. Sites on an older bridge can
work around it by posting a `page` on the CMS's own host, but the page recorded
for the site owner is then wrong — upgrade instead.

**Diagnostic ladder.** Instrument the handler rather than guessing:

```php
add_action( 'jet-form-builder/form-handler/before-send', function ( $handler ) {
	error_log( 'refer=' . var_export( $handler->refer, true )
		. ' form_id=' . var_export( $handler->form_id, true )
		. ' actions=' . count( jet_fb_action_handler()->get_all() ) );
}, 1 );
```

No line at all → the request died before the actions (this bug, or an invalid
form id). A line with `refer=''` → this bug. A line with a referrer and no
`jet-form-builder/before-do-action/<type>` → the action list, not the request.

Rate limiting hides retries: the bridge throttles per IP (5 per 10 minutes) and
the transient is `nvoos_forge_bridge_forms_rate_` . `md5($ip)`. Delete it
between probes rather than waiting:

```bash
wp transient delete nvoos_forge_bridge_forms_rate_$(php -r 'echo md5("203.0.113.1");')
```

## Enabling Turnstile on the bridge

Three options, and **the site must already render the widget** — the bridge
fails closed, so flipping the provider before the markup ships locks every
visitor out:

```bash
wp option update nvoos_forge_bridge_forms_captcha_provider turnstile
wp option update nvoos_forge_bridge_forms_captcha_site_key  <public site key>
wp option update nvoos_forge_bridge_forms_captcha_secret    <secret>

Undo with `wp option update nvoos_forge_bridge_forms_captcha_provider ''` —
the gate runs only when the provider is `turnstile` *and* the secret is
non-empty, so clearing either one restores unverified delivery.
```

Then `manifest.forms.turnstile = { "siteKey": "<public>", "action":
"nvoos_forge_form" }` drives `Form.astro`, and the bridge verifies `success` +
`action` + `hostname` (the hostname must equal the allowlisted origin).

**Verify the pair before trusting it.** A dummy token separates a wrong secret
from a wrong token:

```bash
curl -s https://challenges.cloudflare.com/turnstile/v0/siteverify \
  -d secret=<secret> -d response=dummy
# invalid-input-response -> secret is valid
# invalid-input-secret   -> wrong or rotated secret
```

**Every host the site is previewed on needs a widget entry.** Turnstile only
issues a token on hostnames in the widget's domain list, and the bridge pins the
verified hostname to the origin, so a preview host missing from the widget list
fails twice over. Add the preview host at creation time — it cannot be inferred
from the repository, because the forge does not record the deployed URL.

A Turnstile **write** needs the `challenge-widgets.write` (Turnstile Sites
Write) scope. A read-only Cloudflare connection can list widgets but cannot
create one: it answers `403 Authentication error` and names the accepted scopes.
Creating the widget in the dashboard is the fallback.

## Cloudways SSH uploads are shell-jailed

`scp` to an absolute path outside the login home reports
`dest open "…": No such file or directory` even when the directory is writable.
Copy to the home directory first, then `cp` inside the SSH session:

```bash
scp -i key local.php user@host:file.php
ssh -i key user@host "cp file.php /home/<acct>.cloudwaysapps.com/<app>/public_html/…"
```

The same jail makes `wp eval-file /tmp/x.php` answer *does not exist* after a
successful `scp /tmp/x.php` — the file landed in the home directory instead.

### Creating the form without the editor

The wp.org slug is **`jetformbuilder`** — `wp plugin install jet-form-builder`
reports "Plugin not found". Install with `wp plugin install jetformbuilder
--activate`.

A form is a `jet-form-builder` post plus two meta records. Idempotent recipe:

```php
$form_id = wp_insert_post( array(
	'post_type'    => 'jet-form-builder',
	'post_status'  => 'publish',
	'post_title'   => 'Contact',
	'post_content' => '<!-- wp:jet-forms/form-block -->'
		. '<!-- wp:jet-forms/text-field {"name":"name","label":"Name","required":true} /-->'
		. '<!-- wp:jet-forms/text-field {"name":"email","label":"Email","required":true,"field_type":"email"} /-->'
		. '<!-- wp:jet-forms/textarea-field {"name":"message","label":"Message","required":true} /-->'
		. '<!-- wp:jet-forms/submit-field {"label":"Send"} /-->'
		. '<!-- /wp:jet-forms/form-block -->',
) );

update_post_meta( $form_id, '_jf_actions', wp_json_encode( $actions ) );
update_post_meta( $form_id, '_jf_args', wp_json_encode( array( 'load_nonce' => 'hide' ) ) );
```

Verify the write, do not assume it:

```bash
wp post list --post_type=jet-form-builder --fields=ID,post_title,post_status
wp post meta get <id> _jf_actions
wp post meta get <id> _jf_args
```

`jet_form_builder()->post_type->get_actions( $id )` is the reader the handler
uses; if it returns a non-empty array with the expected `type`, the association
is real rather than merely present in the database.

## Installing the bridge from the repo: two gaps that read as bugs (2026-12-12)

### 1. `vendor/` is empty in the repository

`plugins/nvoos-forge-bridge/vendor/` is empty in git — the release build populates
it. Drop the repo folder onto a site and the plugin activates, `/health` answers
`200`, the CORS preflight passes, and then **every submission is a 500**:

```
Uncaught Error: Class "Nvoos\FormsCore\Http\Verdict" not found
  in .../nvoos-forge-bridge/includes/rest/class-nvoos-forge-bridge-forms.php:145
```

The bridge's second autoloader looks in `vendor/nvoos/forms-core/src/`. Stage the
package the way the build does:

```bash
mkdir -p vendor/nvoos/forms-core
cp -r <repo>/lib/forms-core/src vendor/nvoos/forms-core/src
```

21 PHP files under `src/` (`Captcha Config Gate Http Idempotency Payload …`).
Verify by submitting once — `{"ok":true}` means the whole chain resolved.

### 2. Forms are opt-in, and the error says 404

Both must be set or `handle_submit()` refuses before dispatch:

```
nvoos_forge_bridge_forms_enabled = 1
nvoos_forge_bridge_forms_origins = https://site.example        (newline-separated)
```

The refusal is `{"code":"nvoos_forge_forms_disabled", … "status":404}` — a 404
for a *configuration* gap, which reads like a routing problem. `forms_enabled()
&& count(forms_origins()) > 0` is the availability test.

CORS follows WordPress's `allowed_http_origins`, not the bridge: a cross-origin
static site must appear there too, or the browser blocks the preflight even
though the server would accept the POST. Confirm with
`curl -i -X OPTIONS -H 'Origin: https://site.example'
-H 'Access-Control-Request-Method: POST' …/forms/submit` and read
`access-control-allow-origin`.

### Proving it without a browser

A JSON POST with the site's `Origin` is exactly what the enhanced path sends:

```bash
curl -s -X POST https://cms.example/wp-json/nvoos-forge/v1/forms/submit \
  -H 'Origin: https://site.example' -H 'Content-Type: application/json' \
  -d "{\"form\":\"Contact\",\"fields\":{\"name\":\"Test\",\"email\":\"qa@example.com\",\"message\":\"…\"},\"honeypot\":\"\",\"timestamp\":$(date +%s000),\"page\":\"/contact/\"}"
```

`{"ok":true}` = resolved, dispatched and mailed. Budget one email per test.
