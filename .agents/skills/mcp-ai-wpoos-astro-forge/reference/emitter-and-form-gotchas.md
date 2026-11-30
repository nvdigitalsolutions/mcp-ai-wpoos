# Emitter traps, native validation, elevation, and a lying bridge (2026-11-30)

Hard-won from the ECA contact-page session. Every item below cost a build or a
false "done".

## 1. The template-literal emitter trap (three variants, one afternoon)

`lib/eca-ui.ts` (and every `String.raw`/backtick emitter in `lib/`) builds a
`.astro`/`.ts`/`.css` file **inside a JS template literal**. Three distinct ways
that silently corrupts the output:

| Written in the generator | Reaches the file | Result |
|---|---|---|
| a bare `` ` `` in a comment | closes the literal | `SyntaxError`, reported tens of lines later |
| `\/` (escaped slash) in a regex | `/` | `replace(/\/+$/, '')` becomes `replace(//+$/, '')` — reads as a comment |
| `/*` dropped by an edit | ` *` | CSS comment opens nowhere; "Unterminated string token" |

Rules:

- **Never** put a backtick inside an emitted string, even in a comment. Write
  "the submit event", not `` `submit` ``.
- **Never** write a regex literal in emitted code. Use
  `new RegExp('/+$')` (no backslash) or a helper.
- A CSS block comment inside an emitted string must still open with `/*` —
  re-read the line after an edit.
- The failure surfaces late and far away: `npx tsc --noEmit` catches a broken
  literal, `npm test` catches it as 37 failing suites, `forge verify` catches a
  mangled CSS/regex. Run `tsc --noEmit` **before** a 40-second build.

## 2. Native constraint validation blocks the `submit` event

With `required` + `type="email"` and **no** `novalidate`, the browser refuses to
fire `submit` while a field is invalid. A `submit`-only handler therefore never
runs and shows **no** inline message — the visitor only sees the browser bubble.

Fix: listen for `invalid` on each control as well, and paint there:

```ts
field.addEventListener('invalid', () => paint(field, true));
```

Measured on the ECA contact form: empty submit → 4 inline `role="alert"`
messages, `aria-invalid="true"` on all four, zero network requests, focus on the
first field. Proof: `browser_evaluate` after a click, not a screenshot.

## 3. Elevation is a token, not a colour

`.eca-panel` painted `var(--forge-surface)`. On ECA the page **is**
`#f7fafc`, so cards had **1.00:1** figure/ground and read as ghost rectangles.
The user reported this as "the dark theme is applied to other pages" — it was
not: zero `prefers-color-scheme` rules, `color-scheme: light`, `data-theme`
null. **Measure before believing a theme report.**

`--forge-card` (in `DEFAULT_TOKENS`, so `tokens_apply` rewrites it):

```css
--forge-card: color-mix(in srgb, var(--forge-surface), var(--forge-ink) 5%);
```

Derived, so the step is always **away** from the canvas (deeper on light,
lighter on dark) with no scheme media query to forget, and it keeps the
profile's hue. Consumed as `var(--forge-card, var(--forge-surface))` so a tree
whose token block predates the token still renders.

**The cost:** a deeper card lowers muted-text contrast. Measured 4.23:1 on
`#ecf0f1` (fails AA). Darkening the profile's `muted` `#69727d → #616a75`
restored **4.75:1**. Whenever you raise a surface, re-measure the muted pair —
and beware `color(srgb …)` computed values: `parseInt(v)/255` silently treats
them as 0–1 and returns garbage ratios.

## 4. The bridge can answer `200 {ok:true}` and store nothing

The form bridge's ladder is real (origin → rate limit → honeypot → timestamp →
captcha → sanitize → idempotency → dispatch). Proven live on `cms.eca.directory`:

- `POST /wp-json/nvoos-forge/v1/forms/submit` with `Origin: https://eca.directory`
  → `200 {"ok":true,"message":"Accepted."}`;
- the published JetFormBuilder form resolved and its `save_record` **and**
  `send_email` actions were configured —
- and **Form Records stayed at `0`**, twice.

So `ok:true` means "the handler said success", not "the enquiry was stored".
When a site needs a *record*, verify the effect (JFB → Form Records), not the
status code. `WP Mail SMTP Lite` has no Email Log (Pro feature), so delivery
cannot be confirmed from wp-admin on a Lite install.

## 5. The post-cutover origin allowlist

The bridge's `forms_origins` option held **one** entry:
`https://nodejs-1659781-6801643.cloudwaysnodeapps.com` — the app's staging
host, never the public origin. Every real visitor POST from `https://eca.directory`
was `403 nvoos_forge_bad_origin`. **No build-time gate can see this** (it lives
in the CMS option), so a forged form can be perfect and undeliverable.

Probe it without side effects: post with a **filled honeypot** and the candidate
`Origin`. A filled honeypot is discarded *before* dispatch, so a `200` (or the
`400 no form fields` from an empty bag) proves the origin passed, and `403`
proves it did not. CORS preflight must also pass:
`OPTIONS` must reflect `Access-Control-Allow-Origin: https://<public origin>`
with `content-type` in `Access-Control-Allow-Headers`.

`eca.directory` ↔ `cms.eca.directory` is `Sec-Fetch-Site: same-site` (same
registrable domain), which the bridge allows. A CMS on a *different* domain
would be `cross-site` and is rejected by design — such a site needs `direct`.

## 6. Creating a form on the CMS without the React builder

JetFormBuilder's editor is a React app; driving it through Playwright loses
state on navigation (the auto-draft stays empty). The reliable path is the REST
API with the admin nonce (`window.wpApiSettings.nonce`):

```js
fetch('/wp-json/wp/v2/jet-form-builder/11199', {
  method: 'POST', credentials: 'include',
  headers: { 'content-type': 'application/json', 'X-WP-Nonce': nonce },
  body: JSON.stringify({ title, status: 'publish', content, meta: { _jf_actions: actions } }),
});
```

Read a **working** form's `content.raw` first and copy its block vocabulary —
this install has **no `email-field` block**; the email control is
`wp:jet-forms/text-field {"field_type":"email","autocomplete":"email"}`. The
block registry is authoritative:
`wp.blocks.getBlockTypes().filter(b => b.name.startsWith('jet-forms/'))`.
