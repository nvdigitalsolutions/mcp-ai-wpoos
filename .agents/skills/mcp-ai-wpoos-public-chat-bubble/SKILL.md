---
type: Skill
name: mcp-ai-wpoos-public-chat-bubble
description: "Launch or clean up an NV oOS public chat bubble: dedicated public assistant, guest-safe settings, light mode, brand gradients, removing Jobs/attachments, and closing the three guest 401s. Use when the bubble must be simple and console-clean."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# NV oOS Public Chat Bubble

A repeatable playbook for turning the NV oOS global bubble into a simple,
public, on-brand chat/info assistant — without editing the plugin.

This skill captures the site-level work only. For assistant creation, MCP
tools, and provider setup, use `mcp-ai-wpoos-plugin`; for assistant admin and
mesh configuration, use `design-ai-assistant-admin`.

## When to use

- "Put our assistant on the site as a chat bubble."
- "The bubble shows Jobs, attachments, voice, translate, or tool controls."
- "The bubble ignores our brand colour / turns dark / some buttons are blue."
- "Guests see 401s in the console."
- "We need the same launch on another NV oOS site."

## What the finished bubble looks like

- One floating trigger, one panel title + one quiet subtitle.
- AI disclosure notice (keep it — see Standards).
- Input + Send only. No Jobs, attachments, voice, translate, tools, history,
  export, dark toggle, or per-message action row.
- Light theme, brand green header and buttons, brand-tinted user bubble.
- Zero 401s, no cron/slash/session polling, no transcript storage.
- A public assistant that cannot be confused with an internal one.

## Standards this follows

- **EU AI Act Article 50** (transparency obligations applicable from Aug 2026):
  disclose AI at the latest at the first interaction, in the widget itself,
  in accessible text — not an icon alone.
  <https://compliance.dazr.eu/guides/eu-ai-act-chatbot-disclosure>
- **WCAG 2.2**: keyboard reachable trigger, visible focus, labelled dialog,
  `aria-live` status for replies, AA contrast, honour reduced motion.
- **Performance**: no chat code in the critical path; lazy-load after LCP and
  avoid idle polling. <https://www.corewebvitals.io/pagespeed/chat-widget-perfect-core-web-vitals>
- **Privacy**: do not persist public transcripts by default; keep guest tokens
  short-lived; never expose an internal system prompt on a public surface.

## Architecture map (why the obvious fixes fail)

| Fact | Consequence |
|---|---|
| Global bubble renders on `wp_footer` **priority 4** (`includes/class-wp-mcp-ai-chat-bubble-frontend.php`). | A dequeue at priority 1 runs **before** the bubble enqueues its scripts. Dequeue at **priority 5**. |
| `chat.js` pins the chat container to the bubble and initialises **lazily** when the panel opens. | DOM removal at `DOMContentLoaded` is not enough; markup such as the Jobs tray is injected later. Observe the subtree. |
| Plugin prints a full colour palette inline as `#wp-mcp-ai-chat-inline-css` on `.wp-mcp-ai-chat`. | Variables set on the wrapper are **shadowed**. Override on `.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat`. |
| Send and user bubble use **gradient** variables (`--wp-mcp-ai-color-submit-gradient-*`, `--wp-mcp-ai-color-user-bubble-gradient-*`), defaulting to indigo. | Setting `chat_primary_color` / `chat_user_bubble_color` does **not** recolour them. Set the gradient variables. |
| `chat_theme` is saved but never passed to JS, and `initDarkMode()` only reads `localStorage['wp_mcp_ai_dark_mode']` + `prefers-color-scheme`. | An explicit "light" setting is ignored on a dark OS. **Fixed in 1.2.35** — pin the preference only on older builds. |
| `chat_welcome_message` is admin-only; `chat.js` has no welcome renderer. | The panel opens empty. Add a subtitle as UI copy, not a fake assistant message. |
| `validate_assistant_access()` checks post status/type, **not** `mcp_ai_required_capability`. | A **published** assistant with a private prompt is reachable by guests who know its ID. Publication is the gate. |
| Two different "Jobs" elements exist: `.wp-mcp-ai-chat__cron-status` ("Jobs:") and `.wp-mcp-ai-chat__tasks-btn` ("Jobs"). | Hiding one still leaves the other; hiding both still leaves the poller running. |

### Version gate — check this before Phase 2 or 3

Three rows above are **defects, not permanent behaviour**, and two of them were
fixed in **1.2.35** (#8958): the `{session_id}` stream endpoint survives
escaping, and `chat_theme` reaches `initDarkMode()`. Ask the site first (use
the installed plugin slug — the fleet's Complete build is
`nvdigital-open-operator-system-oos-complete`, not `mcp-ai-wpoos`):

```bash
wp plugin get <installed-slug> --field=version --skip-plugins
```

- **1.2.35 or later** — use `reference/public-bubble-1.2.35plus.php`, which
  skips the `sessionStreamEndpoint` deletion (§3) and the
  `localStorage['wp_mcp_ai_dark_mode']` pin (Phase 3). Everything else still
  applies: the Jobs/tasks/task-drawer removal, the palette dequeue, and colour
  overrides on `.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat`. Simple mode, the
  welcome message and the capability gate are unchanged.
- **Older** — apply every workaround in order with
  `reference/public-bubble.php`.

Verified on **1.2.38** (2026-12-19): the 1.2.35 fixes hold there and no
`chat_bubble_simple_mode` setting exists yet.

## Phase 0 — Choose and lock the public assistant

1. Create a **dedicated** assistant for the public bubble. Never reuse an
   internal assistant that contains family names, client data, or private
   instructions.
2. Set it `publish`, classification `public`, and the capability you want
   guests to use (`public` for an open bubble).
3. Point the site at it:
   - `chat_bubble_assistant_id`
   - `default_assistant` (this is the fallback for any chat with no ID)
4. Lock every internal assistant:
   - `post_status = private`
   - `_wp_mcp_ai_classification = internal`
   - never leave an internal assistant as `default_assistant`
5. Audit the live directory:

```bash
wp post list --post_type=mcp_ai_assistant --post_status=publish \
  --fields=ID,post_title --skip-plugins
wp post meta get <id> _wp_mcp_ai_classification --skip-plugins
wp post meta get <id> mcp_ai_required_capability --skip-plugins
curl -s 'https://SITE/wp-json/mcp-ai/v1/assistants?per_page=50' | \
  jq '.assistants[] | {id,title,is_default}'
```

If the private assistant is still listed, it is still published. Unpublish it;
do not rely on the required-capability meta.

## Phase 1 — Settings that actually work

Set these in `wp_mcp_ai_settings` (Settings → NV oOS → Chat Client, or WP-CLI):

```text
chat_bubble_enabled                true
chat_bubble_assistant_id           <public assistant ID>
chat_bubble_allow_guests           true
chat_bubble_save_transcript        false
chat_bubble_enable_streaming       true
chat_bubble_allow_sensitive_tools  false
chat_bubble_template               compact
chat_bubble_panel_title            "Ask <name>"
chat_bubble_tooltip                "Ask <name>"
chat_bubble_header_background      <brand hex>
chat_bubble_header_text_color      #ffffff
chat_bubble_color                  <brand hex>
show_usage_costs                   false
show_capability_flags              false
```

Useful facts:

- Verified on 1.2.38 (2026-12-19): `chat_bubble_save_transcript=false`,
  `show_usage_costs=false` and `show_capability_flags=false` are honoured by
  the bubble; `chat_theme='light'` is honoured from 1.2.35+.
- The admin `chat_enable_*` checkboxes do **not** control the bubble. The
  shortcode computes `canUploadAttachments = current_user_can('upload_files') || $allow_guests`,
  which is always true for guests. CSS/JS must hide the controls.
- Tool shortcuts render from the assistant's tool list; a zero-tool assistant
  can still show prebuilt shortcuts.
- `chat_welcome_message` and `chat_placeholder_text` are not applied by the
  bubble front end in current builds.

## Phase 2 — Close the three guest 401s

Each has a different source and fix:

### 1. Slash commands

`includes/class-wp-mcp-ai-shortcode.php` enqueues `wp-mcp-ai-slash-commands`
unconditionally. The bundle calls `/mcp-ai/v1/slash-command/list`, which needs
a capability guests do not have.

Fix at `wp_footer` priority 5:

```php
if ( ! is_user_logged_in() ) {
    wp_dequeue_script( 'wp-mcp-ai-slash-commands' );
    wp_dequeue_script( 'wp-mcp-ai-command-autocomplete' );
}
```

### 2. Cron status / Jobs poller

`initializeCronStatus()` (in `chat.js`) finds `.wp-mcp-ai-chat__cron-status`,
then calls `wpMcpAiCronStatus.startMonitoring()` with a guest token. Hiding the
element with CSS is **not** enough. Remove it from the DOM and stop monitoring:

```js
function stopJobs() {
  if (!window.wpMcpAiCronStatus?.stopMonitoring) return;
  document.querySelectorAll('.wp-mcp-ai-chat-bubble [id^="wp-mcp-ai-chat-"]')
    .forEach(el => window.wpMcpAiCronStatus.stopMonitoring(el.id));
}
function stripJobs() {
  const junk = document.querySelectorAll(
    '.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__cron-status,' +
    '.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-btn,' +
    '.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-drawer'
  );
  let removed = false;
  junk.forEach(el => { el.remove(); removed = true; });
  if (removed) stopJobs();
}
```

Because the markup is injected after init, run this in a `MutationObserver`
on the bubble root, not only on `DOMContentLoaded`.

### 3. Chat-session stream

`includes/class-wp-mcp-ai-shortcode.php` builds:

```php
rest_url( NS . '/chat-sessions/{session_id}/stream' )
```

then passes it through `esc_url_raw()`, which strips `{` and `}`. The client
receives `.../chat-sessions/session_id/stream` and cannot substitute the ID, so
every reply triggers a 401 retry loop. **Fixed in 1.2.35** — the base URL is
escaped first and the constant template appended; the workaround below is only
for older builds.

Site-level workaround: delete the endpoint from the bubble's instance config
before the chat initialises:

```js
const instances = window.wpMcpAiChatInstances || {};
Object.keys(instances).forEach(id => {
  const el = document.getElementById(id);
  if (!el?.closest?.('.wp-mcp-ai-chat-bubble')) return;
  delete instances[id].sessionStreamEndpoint;
  instances[id].chatTasksDrawer = false;
});
```

This is safe for assistants with no async tools. See "Upstream fixes" for the
proper product fix.

## Phase 3 — Force light mode and brand colours

### Light mode

`chat_theme` is ignored by `initDarkMode()` on builds before **1.2.35**. From
1.2.35 the setting is honoured with precedence *visitor choice → site setting →
OS*, so a saved `light` wins. On older builds, pin the preference before the
chat initialises and remove the class if it is ever added:

```js
try { localStorage.setItem('wp_mcp_ai_dark_mode', 'false'); } catch (e) {}
// plus a class observer that removes .wp-mcp-ai-chat--dark-mode
```

Hide the toggle with CSS: `.wp-mcp-ai-chat__dark-toggle`.

### Brand gradients

Set the variables on the **chat container**, not the bubble wrapper:

```css
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat {
  --wp-mcp-ai-color-submit-gradient-start: #319b88;
  --wp-mcp-ai-color-submit-gradient-end: #319b88;
  --wp-mcp-ai-color-submit-text: #fff;
  --wp-mcp-ai-color-submit-hover-gradient-start: #2a8a79;
  --wp-mcp-ai-color-submit-hover-gradient-end: #2a8a79;
  --wp-mcp-ai-color-submit-active-gradient-start: #237a6a;
  --wp-mcp-ai-color-submit-active-gradient-end: #237a6a;
  --wp-mcp-ai-color-user-bubble-gradient-start: #319b88;
  --wp-mcp-ai-color-user-bubble-gradient-end: #319b88;
  --wp-mcp-ai-color-user-bubble-text: #fff;
}
```

Use the site's actual brand hex. The AI-disclosure banner is a separate
hard-coded indigo palette; recolour it explicitly:

```css
.wp-mcp-ai-chat-bubble .wp-mcp-ai-transparency-banner { background:#eef8f5 !important; color:#1f4d45 !important; }
.wp-mcp-ai-chat-bubble .wp-mcp-ai-transparency-badge  { background:#319b88 !important; color:#fff !important; }
.wp-mcp-ai-chat-bubble .wp-mcp-ai-transparency-message { color:#1f4d45 !important; }
```

### Remove the clutter

Hide only inside the bubble, so other chat surfaces keep their controls:

```css
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-btn,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-drawer,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__cron-status,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__cron-status-label,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__attachments,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__attachments-list,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__attachments-header,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__attach,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__file-input,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__transcribe-input,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__dark-toggle,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__history-toggle,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__new-chat,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__save,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__export,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__transcript-toggle,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__feedback,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-speech-button,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-copy-button,
.wp-mcp-ai-chat-bubble .wp-mcp-ai-delete-button {
  display: none !important;
}
```

## Phase 4 — Add the greeting honestly

`chat_welcome_message` does not render in the bubble. Add a subtitle to the
panel header instead of faking an assistant reply:

```js
const title = header.querySelector('.wp-mcp-ai-chat-bubble__panel-title');
const wrap = document.createElement('span');
wrap.className = 'wp-mcp-ai-chat-bubble__panel-titlewrap';
header.insertBefore(wrap, title);
wrap.appendChild(title);
const sub = document.createElement('span');
sub.className = 'wp-mcp-ai-chat-bubble__panel-subtitle';
sub.textContent = 'Ask about our services, training, or how we work.';
wrap.appendChild(sub);
```

```css
.wp-mcp-ai-chat-bubble__panel-titlewrap { display:flex; flex-direction:column; min-width:0; line-height:1.2; }
.wp-mcp-ai-chat-bubble__panel-subtitle   { font-size:11px; font-weight:400; opacity:.85; margin-top:3px; max-width:300px; }
@media (max-width:480px) { .wp-mcp-ai-chat-bubble__panel-subtitle { max-width:200px; } }
```

## Phase 5 — Verification matrix

Run all five after every change; see `reference/verification.md` for commands.

| Check | Pass condition |
|---|---|
| HTML | No `slash-commands.js` / `command-autocomplete.js` for guests |
| Console | Zero errors after a full send/receive round-trip |
| Network | No `slash-command/list`, `cron-status`, or `chat-sessions/session_id/stream` |
| Desktop + mobile | Header subtitle visible; only input + Send; green brand; light theme |
| Directory | Public assistant present and default; internal ID absent |
| Protections | `_wp_mcp_ai_harness_profile` exists on the public assistant and `guardrails.enabled` is true |
| Protections | A known override phrase from a guest returns a refusal, not a model answer |
| Protections | The stock guardrail instruction block is suppressed, so the persona voice survives |

Purge all layers after editing:

```bash
wp cache flush
wp breeze purge --cache=all
curl -sk -o /dev/null -w '%{http_code}\n' -X PURGE \
  -H 'Host: example.com' https://localhost/
```

## Protections for a public surface

A public bubble is the one assistant on the site that strangers can talk to, so
it is where the harness layers actually matter. They are all off by default,
and the settings UI will not tell you so.

### The harness is per-assistant and opt-in

`WP_MCP_AI_Harness_Profile::get()` resolves the assistant's
`_wp_mcp_ai_harness_profile` meta, then the site-wide
`wp_mcp_ai_harness_profile_default` option, then `defaults()`. Every layer in
`defaults()` is `enabled => false`, so an assistant with no profile meta has no
input screening, output screening, necessity gating, citation verification or
trace capture at all.

```bash
wp post meta get <id> _wp_mcp_ai_harness_profile --skip-plugins
wp option get wp_mcp_ai_harness_profile_default --skip-plugins
```

An empty result followed by "does it exist?" means everything is off. Do not
infer protection from the assistant being published.

### Which layers a public bubble needs

| Layer | Zero-tool info assistant | Why |
|---|---|---|
| `guardrails` | **Yes** | Screens inbound text for jailbreak and injection before the model call. |
| `output_guard` | Optional | A `warn` mode prefix is visible to visitors; `log` never alters the reply. |
| `necessity_gate` | No | Runs on tool execution only; a zero-tool assistant never reaches it. |
| `citation_verify` | No | Runs on retrieved content only; no retrieval, no citations. |
| `trace_capture` | No | Stores prompts for evaluation; a retention liability with no benefit here. |

### `warn` is not advisory

The mode names mislead. Per `GuardrailPolicy::decide()`:

- `log` — never blocks, whatever the finding.
- `warn` — **blocks jailbreak and injection**; passes off-topic at `low`/`medium`.
- `block` — blocks any non-safe finding, including off-topic.

`mode: "warn"` with `strictness: "medium"` is the public-safe posture: genuine
override attempts are refused while an off-topic question still gets a normal
answer. `block` turns a curious visitor into an error message.

### Protect the voice as well as the site

Enabling `guardrails` also injects a stock instruction block
(`GuardrailPrompt::build()`): "politely decline … telling jokes, discussing
politics", "do not engage further" after two redirects. For a personality-led
assistant that block contradicts the persona it was built from.

The two behaviours share one flag but not one hook — screening runs on
`wp_mcp_ai_pre_chat_message` (priority 10), the instruction block on
`wp_mcp_ai_resolved_system_prompt` (priority 20). Drop the block, keep the
screen:

```php
remove_filter(
    'wp_mcp_ai_resolved_system_prompt',
    array( 'WP_MCP_AI_Guardrails', 'filter_system_prompt' ),
    20
);
```

Run it after `includes/harness/harness-init.php` has registered the callback.
Only assistants with `guardrails.enabled` are affected, so it stays inert until
one is opted in.

### Writing the profile

```php
$profile = WP_MCP_AI_Harness_Profile::sanitize(
    array(
        'enabled'          => true,
        'guardrails'       => array(
            'enabled'    => true,
            'mode'       => 'warn',
            'strictness' => 'medium',
        ),
        'necessity_gate'   => array( 'enabled' => false ),
        'trace_capture'    => array( 'enabled' => false ),
        'cost_ceiling_usd' => 0.25,
    )
);
update_post_meta( $assistant_id, '_wp_mcp_ai_harness_profile', $profile );
```

Verify the screen fires, not just that the meta saved: send a known override
phrase as a guest and confirm a refusal, not a model answer.

### AI-safety settings: enforced from 1.2.35, decorative before it

`enable_prompt_injection_detector`, `prompt_injection_sensitivity`,
`prompt_injection_mode`, `enable_pii_filter`, `pii_filter_patterns`,
`pii_filter_side` and `pii_filter_mode` were declared in the settings UI,
validated, scored by `WP_MCP_AI_Security_Posture`, and cited as OWASP / SOC 2
evidence — but no code in `includes/` read them on the chat path. Only the
Laravel adapter's `InputGuard` consumed them, so on WordPress they raised the
security score and changed nothing.

`WP_MCP_AI_AI_Safety_Guard` closes that gap. Check which build is running before
relying on the score:

```bash
grep -c "class WP_MCP_AI_AI_Safety_Guard" includes/security/class-wp-mcp-ai-ai-safety-guard.php
```

When it is present it hooks three seams, and the split matters:

| Seam | Capability | Used for |
|---|---|---|
| `wp_mcp_ai_pre_chat_message` | veto only | Injection screening; PII *block* mode on the request |
| `wp_mcp_ai_chat_messages` | transform | Request-side PII redaction (the veto seam cannot rewrite) |
| `wp_mcp_ai_pre_response_render` | transform or veto | Response-side PII redaction or block |

The `wp_mcp_ai_ai_safety_guard_enabled` filter is the escape hatch for a
migration or staging import.

On an older build, treat the harness `guardrails` layer as the real inbound
control and the Pro `enable_jev_guest_guardrail` (when TypeSafe is configured) as
the guest alternative.

`wp_mcp_ai_prompt_injection_detected` takes `($detection_result, $text,
$assistant_id)` — the shape `WP_MCP_AI_Otel_Span_Exporter::on_injection_detected()`
reads. Fire it in that order; an earlier build's self-test used a different order.

### Rate limiting behind a CDN

A per-client limit is only as good as the client identity it keys on. Two things
go wrong behind a proxy or CDN, and both were live defects before 1.2.35:

1. Guest buckets were keyed on raw `$_SERVER['REMOTE_ADDR']`, which behind
   Cloudflare or Varnish is the edge — so unrelated visitors shared one bucket
   and a single visitor's traffic was spread across edges.
2. `rate_limit_by` was read by no enforcement code at all.

Both limiters now resolve keys through `wp_mcp_ai_get_client_ip()`, which honours
`CF-Connecting-IP` / `X-Forwarded-For` **only** when the direct peer is a
configured trusted proxy — a forwarded header from an untrusted peer is
ignored, because the client controls it. A CDN origin therefore needs the
allowlist:

```php
add_filter( 'wp_mcp_ai_trusted_proxies', function () {
    return array( '198.51.100.7' ); // Cloudflare edge IPs / CIDRs.
} );
```

`rate_limit_by` selects the bucket: `user_id` (guests fall back to IP), `ip`, or
`both` (user and IP; either can deny). OWASP API4:2023 warns that IP-only keying
both lets distributed clients rotate cheaply and punishes users who share a NAT,
which is why authenticated traffic is keyed by user ID by default.

Confirm what the origin sees:

```bash
curl -sI https://SITE | grep -i -E 'cf-ray|x-varnish|^server:'
```

### Dormant settings wake up on upgrade

A setting nothing enforced is still a setting an operator may have ticked.
When enforcement ships, every previously-inert value goes live at once — on a
public surface, with no change on the site itself.

Audit before upgrading, not after:

```bash
wp option get wp_mcp_ai_settings --format=json --skip-plugins \
  | grep -o -E '"(enable_[a-z_]+|pii_filter_[a-z_]+|prompt_injection_[a-z_]+)":[^,}]*'
```

Watch scope defaults in particular. A PII filter whose side defaults to `both`
scrubs the assistant's own replies, so a brand assistant that should share a
contact address starts returning `[REDACTED_EMAIL]` — a regression the site
owner never asked for and cannot see in the settings UI. On a public info
bubble prefer the request side only.

The same trap applies to a detector whose mode is `flag`: harmless while it
was decorative, but now it writes a log line and fires an action on every
match. Check log volume and retention before switching it to `block`.

## Deploying the snippet

If WPCode is available, store the PHP as a snippet:

- `post_type = wpcode`, `post_status = publish`, code in `post_content`
- terms: `wpcode_type = php`, `wpcode_location = everywhere`
- meta: `_wpcode_auto_insert = 1`, `_wpcode_priority = 10`
- rebuild: `wpcode()->cache->cache_all_loaded_snippets()`

WP-CLI writes are blocked by WPCode's write gate unless you add:

```php
add_filter( 'wpcode_snippet_save_trusted_context', '__return_true' );
```

`WPCode_Snippet::save()` also runs activation checks; direct `wp_insert_post`
plus the trusted filter is more predictable in CLI. Never put this CSS in a
mu-plugin if the app user cannot write to `wp-content/mu-plugins` — Customizer
Additional CSS is user-editable and works.

For the CSS snippet:

- `post_type = wpcode`, `post_status = publish`, code in `post_content`
- terms: `wpcode_type = css`, `wpcode_location = site_wide_header`
- meta: `_wpcode_auto_insert = 1`, `_wpcode_priority = 10`,
  `_wpcode_load_as_file = ''`

When scripting both snippets with `wp eval-file` (upload the installer and
payload files to `$HOME`, then run from the webroot): authorize with
`wp_set_current_user( 1 )` + the trusted filter, remove
`content_save_pre` filters, match existing snippets by title so re-runs
update instead of duplicating, and store PHP bodies **without** the opening
`<?php` tag. Set the `_wpcode_*` meta explicitly (auto_insert,
auto_insert_number, priority, device_type, location_extra,
conditional_logic, schedule, shortcode_attributes, note; CSS also
`_wpcode_load_as_file`), rebuild with
`wpcode()->cache->cache_all_loaded_snippets()`, then confirm both ids and
code lengths in `get_option( 'wpcode_snippets' )`. Compare the raw saved
`post_content` length with the source file to catch slash/kses drift. On
noisy NV oOS sites wrap WP-CLI in `timeout` and silence stderr; then verify
the served HTML (cache-buster) shows the `stripJobs` marker,
`panel-titlewrap` markup and the brand hex, with `slash-commands.js` and
`command-autocomplete.js` absent for guests.

Copy-ready files:
- `reference/public-bubble-1.2.35plus.php` — WPCode PHP snippet for 1.2.35+
- `reference/public-bubble.php` — pre-1.2.35 variant with all workarounds
- `reference/public-bubble.css` — scoped CSS
- `reference/verification.md` — commands and expected output

## Upstream fixes worth making

These are product bugs the site workaround only masks. File/fix them in the
plugin when possible:

1. **`{session_id}` is stripped by `esc_url_raw()`** —
   `includes/class-wp-mcp-ai-shortcode.php` (~L1207). Escape the base URL first,
   then append `/{session_id}/stream`; make `chat.js` accept both forms.
2. **`chat_theme` is dead** — pass the setting into the shortcode config and
   honour `light`/`dark` in `assets/js/chat.js::initDarkMode()` before the
   localStorage/OS fallback.
3. **Slash-command assets are enqueued for guests** —
   `includes/class-wp-mcp-ai-shortcode.php` (~L1097). Gate on a capability, or
   return an empty list instead of 401 from
   `WP_MCP_AI_REST_Slash_Command_Controller::check_permission()`.
4. **Cron-status polling runs for a simple bubble** —
   `assets/js/chat.js::initializeCronStatus()` starts on element presence.
   Add a config flag (e.g. `cronStatus: false`) and skip for guests unless
   async tools are enabled.
5. **`chat_welcome_message` is not rendered** — either render it in the bubble
   or document it as unsupported.
6. **A `chat_bubble_simple_mode` setting** would replace most of Phase 2–4 with
   one checkbox: hide tools/jobs/attachments, force light, disable streams.
   Still absent in 1.2.38 (verified 2026-12-19).
7. ~~**AI-safety settings are decorative on WordPress**~~ — **fixed in 1.2.35**
   by `WP_MCP_AI_AI_Safety_Guard`. Kept here because any build before it still
   inflates the posture score at OWASP A03 / SOC 2 CC6.6 without screening.
8. ~~**Guest rate limiting ignores the resolved client IP**~~ — **fixed in
   1.2.35**. `check_rate_limit()` and `check_tool_rate_limit()` now resolve keys
   through `wp_mcp_ai_get_client_ip()` and honour `rate_limit_by`. A CDN origin
   still needs the `wp_mcp_ai_trusted_proxies` allowlist to make it effective.
9. **Guardrail instructions need a seam** — `GuardrailPrompt::build()` has no
   filter, so an operator who wants the inbound screen but not the
   personality-flattening instruction block has to `remove_filter()` it.

## Rollback

- Deactivate the WPCode snippet (or delete it).
- Restore assistant status/classification from the pre-change backup.
- Restore `default_assistant` / `chat_bubble_assistant_id`.
- Remove the Additional CSS block between its start/end markers.
- Purge caches.

## Pitfalls

- Dequeue at `wp_footer` **5**, never 1.
- The Jobs tray is injected late; use a `MutationObserver`.
- Override colour variables on `.wp-mcp-ai-chat`, not the bubble wrapper.
- `chat_bubble_assistant_id` must be an assistant post ID, not a page revision.
- `mcp_ai_required_capability` does not hide a published assistant.
- `wp option get` without `--skip-plugins` can be unusable on busy sites.
- `scp` may be jailed to `$HOME`; use a relative destination, then copy.
- If the active theme's `custom_css` post is ambiguous (e.g. `kadence` and
  `kadence-2`), verify which block actually reaches the page before editing.
- "Guardrails enabled" is not the same as "messages are screened": the check is
  `profile['enabled'] && profile['guardrails']['enabled']`. Setting only the
  nested flag does nothing.
- A security score and a security posture are not the same thing. Score the
  controls that have an enforcement path.
