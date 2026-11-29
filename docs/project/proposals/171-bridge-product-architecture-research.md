# Research — Bridge Product Architecture (Proposal 171)

**Companion to:** [`171-bridge-product-architecture-proposal.md`](./171-bridge-product-architecture-proposal.md)
**Date:** 2026-11-29
**Method:** primary sources (developer.wordpress.org, gnu.org, owasp.org, ietf.org, developers.cloudflare.com, docs.github.com) plus vendor documentation for the comparables. No secondary summaries were used where a primary source existed.
**Scope:** four questions — (1) what a wp.org plugin may and may not sell, (2) which licence can be consumed by which, (3) what the open-core model actually requires, (4) which published standards define the ingress controls the two bridges implement.

---

## 1. Summary of findings

1. **A wp.org plugin may not be trialware.** Guideline 5 forbids locked, disabled, expiring, or quota-limited functionality in the distributed plugin. A paid tier for the *same* plugin is the exact pattern named. The documented safe structure is two plugins: free contains no paid code.
2. **"Move it to our server" is not an escape hatch.** Guideline 6 names it. Licence-validation-only services are permitted; moving code out to justify a fee is not.
3. **The Forge Bridge may not serve the Astro Bridge's updates.** Guideline 8 forbids serving updates for a plugin from anywhere other than wp.org, and forbids installing premium versions from non-wp.org servers.
4. **MIT and GPL compose one way.** MIT may be included in GPL. GPL may not be relicensed to MIT by anyone other than the copyright holder, and code that is a derivative of WordPress inherits GPL as a practical matter.
5. **Open-core works when the core is genuinely usable standalone** under an OSI licence and the paid surface is an adjacent product, not a gate on the core.
6. **Freemium conversion is 1–3% for WordPress plugins at the stage this repo is at.** Planning above that is planning on the top quartile.
7. **The ingress controls the two bridges implement each have a current, named standard** — OWASP CSRF, ASVS 5.0.0, Turnstile server-side validation, IETF Idempotency-Key, IETF RateLimit, GitHub webhook HMAC — and neither bridge conforms to all of them.

---

## 2. WordPress.org plugin guidelines

**Source:** WordPress.org Detailed Plugin Guidelines — https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ (page carries a 2026 review date).

### 2.1 Guideline 1 — licence

Plugins must be GPL-compatible. GPLv2 or later is *recommended*; GPLv3 is compatible and permitted. The Forge Bridge declares GPLv3 or later in both the plugin header and `readme.txt`, which satisfies this.

### 2.2 Guideline 5 — no trialware

The guideline prohibits functionality that is:

- locked or disabled behind a payment,
- time-limited or expiring,
- quota-limited (a cap on uses per period),
- available only through a sandbox or an external API that the plugin could have implemented locally.

What *is* permitted: selling a service (guideline 6), and upselling within guideline 11's constraints.

**Relevance to Question 2.** Option A (Astro Bridge as the paid tier of the Forge Bridge) requires one of two shapes:

- the licence gate ships inside the wp.org-distributed free plugin → the free plugin contains locked capability → **G5 violation**; or
- the free plugin is a crippled fork of the paid plugin → the same violation, described differently.

The guideline's own framing is that premium capability belongs in a **separate add-on plugin hosted outside wp.org**, so the distributed plugin contains no premium code at all. That is option B in the proposal.

### 2.3 Guideline 6 — no fake services

The guideline prohibits two things specifically:

- a plugin that only validates a licence key, where the actual functionality is elsewhere;
- **moving code out of the plugin into a service purely to justify charging for it.**

Permitted: a genuine service (hosted infrastructure, an API that cannot be implemented locally).

**Relevance.** "The storefront is the paid service and the bridge is the free client" is legitimate only because the storefront is a genuinely different artefact (a headless runtime over Astro + WooCommerce), not a capability the free plugin declined to implement. Under option A this distinction collapses: the free plugin would be withholding something it could do.

### 2.4 Guideline 8 — updates

The plugin may not serve updates from any server other than wp.org, and may not install premium versions from non-wp.org servers.

**Relevance.** This is the hard constraint on D-9. The Astro Bridge's licence validation and update delivery must live in the Astro Bridge's own code. The Forge Bridge must never be a conduit, an installer, or an update proxy for it — not even "check for updates and show a link".

### 2.5 Guideline 11 — admin hygiene

No hijacking the admin dashboard; notices must be dismissible and scoped to the plugin's own screens. A full-screen interstitial on activation or an undismissible banner is a common review failure.

**Relevance.** Any cross-sell from the Forge Bridge to the Astro Bridge must be a link in the Forge Bridge's own settings page or readme, never a notice.

### 2.6 Guideline 17 — naming

A slug may not begin with another product's term.

**Relevance.** `nvoos-forge-bridge` is fine. Any future wp.org submission must not be named in a way that leads with `nvoos-astro-bridge`'s term, and vice versa.

### 2.7 The documented freemium structure that passes review

**Source:** "How to structure a freemium WordPress plugin that passes wporg review" — https://dev.to/rebel_studios/how-to-structure-a-freemium-wordpress-plugin-that-passes-wporg-review-2hlf

The pattern described, which matches the guidelines' intent:

1. **Two plugins.** Free and Pro are separate downloads.
2. **Free contains zero paid code.** No dormant classes, no feature flags that unlock on a licence, no obfuscated blocks.
3. **Free exposes a filter defaulting to false** — e.g. `myplugin_is_pro` — so the Pro plugin can hook in and advertise itself through the free plugin's extension points.
4. **Pro is an off-site product** that depends on the free plugin and registers itself.

**Relevance.** This is exactly the shape `nvoos-forge-pro` would take under option D, and it is why option D is compatible with G5 while option A is not. It is also the shape the Astro Bridge must *not* adopt, because the Astro Bridge is not an add-on to the Forge Bridge — it is a different product.

---

## 3. Licensing

### 3.1 MIT, Apache-2.0, proprietary — compatibility

**Source:** GNU license list — https://www.gnu.org/licenses/license-list.html

| Licence | GPL-compatible? | Note |
|---|---|---|
| MIT / Expat | **Yes** | Permissive; may be included in a GPL work |
| Apache-2.0 | **Only with GPLv3** | The patent clause is incompatible with GPLv2 |
| Proprietary | **No** | Nonfree; cannot be combined with GPL code in one work |

**Relevance.** `lib/forms-core/` as MIT is consumable by both the GPL Forge Bridge and the proprietary Astro Bridge without any special permission. Apache-2.0 would have worked for the Astro Bridge but not a GPLv2 consumer — irrelevant here, but MIT is the safer choice for a library intended for the widest possible reuse.

### 3.2 Plugins, derivative works, and the combined-work question

**Source:** GNU GPL FAQ — https://www.gnu.org/licenses/gpl-faq.html

Three points from the FAQ bear directly on this proposal:

1. **Linking GPL and proprietary code creates a combined work** that must be licensed as a whole under the GPL. The mechanism of communication matters: pipes, sockets, and command-line arguments between separate programs are the classic "aggregate" case; shared address space and shared internal data structures are the classic "one program" case.
2. **A plugin that forms one combined program with a GPL host must itself be GPL-compatible.** This is the FSF's stated position, and it is the position the WordPress project also takes for plugins and themes.
3. **GPLv3 §7 permits additional permissions over a defined interface**, which is the recognised mechanism for a GPL core to support proprietary modules. The FAQ quotes the standard "controlled interface" boilerplate used for this purpose.

**Relevance.**

- Option B is the clean case: two separate programs, communicating over HTTP, with an MIT library in both. Nothing in the FAQ is engaged.
- Option A is the hard case: one plugin containing both licences. The reviewer is entitled to ask the combined-work question, and the repo's own position (Proposal 145) already answers it — WordPress plugins inherit the GPL.
- The §7 seam is recorded in the proposal but not relied upon, because relying on it would mean shipping proprietary code inside a GPL plugin, which is a materially harder posture than two products.

### 3.3 The repo's own precedent

**Source:** Proposal 145 (`145-okf-core-extraction-and-licence-proposal.md`) and `bin/check-license-boundary.sh`.

The repo already holds four differently-licensed products in one tree, and the boundary script asserts both directions:

- `includes/` — GPL-3.0-or-later (ships to wp.org)
- `lib/core/src/` — MIT (`nvoos/core`)
- `addons/pro/includes/`, `addons/canvas/` — proprietary
- `docker/laravel/` — commercial

The script's own doctrine: *"MIT may be consumed by GPL and by proprietary code, but neither may flow back into lib/core, and an MIT header inside a proprietary tree is a relicensing bug even though it is not a GPL violation."*

**Relevance.** `lib/forms-core/` is not a new pattern; it is the existing pattern with one more MIT root. Proposal 145 also establishes that relicensing is permissible **prospectively** for code NV authored, while already-distributed copies keep their grant.

---

## 4. The open-core model

### 4.1 Definitions

**Sources:** Wikipedia, *Open-core model* — https://en.wikipedia.org/wiki/Open-core_model · Open Core Ventures handbook — https://handbook.opencoreventures.com/how-we-work/open-core · OSSAlt, *Open-core vs source-available business models* — https://ossalt.com/guides/open-core-vs-source-available-business-models-2026 · Repoloot, *Open-core business model* — https://repoloot.com/guides/open-core-business-model

Synthesised requirements, consistent across all four:

1. **The core must be genuinely usable standalone under an OSI-approved licence.** A core that only works with the paid component is not open core; it is a demo.
2. **Paid features are proprietary and adjacent**, typically operational scale, hosting, collaboration, or enterprise controls — not a gate on the core's primary function.
3. **The split must be legible to a buyer.** If a customer cannot explain in one sentence why the paid tier exists, the model creates resentment rather than revenue.
4. **The AGPL + commercial dual-licence arrangement is the most cited proven structure** for infrastructure software, because it creates a real reason for commercial users to buy (licence clarity) without withholding capability.

### 4.2 What this implies for the two bridges

| Requirement | Forge Bridge (free) | Astro Bridge (paid) |
|---|---|---|
| Core usable standalone | **Yes** — rebuild, preview, forms, redirects all work with no other NV product | Yes — the storefront runtime works without the Forge Bridge |
| Paid surface adjacent, not a gate | n/a | **Yes** — the paid thing is the storefront runtime, not a locked guard |
| One-sentence justification | "Free bridge so a rebuilt site keeps working" | "The runtime that makes a headless storefront a commerce system" |
| Licence clarity as a purchase reason | n/a | Yes — proprietary licence, support, updates |

### 4.3 Community friction

All four sources name the same failure mode: a **CLA** (contributor licence agreement) is the most common source of community friction in open-core projects, because it asks contributors to assign rights they may not want to assign. **DCO** (developer certificate of origin) is the low-friction alternative: the contributor asserts they have the right to submit, and no rights transfer.

**Relevance.** `lib/forms-core/` is a candidate for outside contribution (it is a small, well-specified library). OQ-3 recommends DCO.

---

## 5. Freemium and conversion economics

### 5.1 Published figures

| Source | Figure | Notes |
|---|---|---|
| First Page Sage (2026), via Userpilot — https://userpilot.com/blog/freemium-to-premium/ | average freemium conversion **3.7%** | range 2.6% (EdTech) → 5.8% (RegTech) |
| Userpilot / Freemius — https://freemius.com/blog/increase-freemium-upgrades-wordpress-plugin-theme/ | feature-gated freemium **~2.1%** baseline; up to **7.4%** with product-led growth tactics | the uplift comes from in-product activation, not from a bigger paywall |
| OpenView (2025), cited in the same sources | median B2B SaaS free-to-paid **~2.6%**; top quartile **5–8%** | |
| WordPress-plugin practitioner reporting (2026) — https://jakeinsight.com/side-income/2026-03-30-recurring-revenue-from-wordpress-plugin-developmen/ | early-stage plugin conversion **1–3%** | for plugins without a product-led motion |

### 5.2 How to read them

- The **3.7% average** is dominated by products with a mature activation funnel; it is not a planning number for a new plugin.
- The **2.1% baseline vs 7.4% with PLG** gap is the important one: the difference is not the paywall, it is whether the user reaches a moment of value before meeting the wall. For a storefront runtime, that moment is "my store is live and taking orders", which is inherently a product-led motion.
- The **1–3%** practitioner range is the honest prior for a wp.org plugin at this repo's stage.

### 5.3 Application

The proposal (§8) uses these as **bounds, not forecasts**:

- Budget the Forge Bridge at zero direct revenue and treat it as distribution.
- Budget the Astro Bridge above the plugin baseline (it is sold to buyers with a budget line) but do not plan on the 7.4% figure.
- Prefer capacity tiers over feature tiers, because capacity scales with the buyer's actual usage and does not create a per-tier support matrix.

### 5.4 The specific trap

Both the Freemius and Userpilot material make the same point in different language: **feature-gating a security or reliability control converts a trust asset into a resentment asset.** A buyer who discovers that spam protection was the paid feature learns that the free tier was deliberately unsafe. For a bridge whose entire value proposition is "this is the safe edge", that is a brand-ending trade. This is the reasoning behind D-7.

---

## 6. Standards for the ingress contract

### 6.1 OWASP Automated Threats

**Source:** https://owasp.org/www-project-automated-threats-to-web-applications/

The project's framing: automated threats are **misuse of valid functionality**, not exploitation of a vulnerability. There is no CVE for a form being submitted 10,000 times; every request is well-formed and authorised.

**Relevance.** This is the argument for a *layered ladder* rather than a single control. No individual check (CAPTCHA, rate limit, honeypot) is sufficient, and each fails in a different way: CAPTCHA fails on accessibility and on determined farms, rate limits fail on distributed sources, honeypots fail against targeted bots. The ladder's value is that the checks fail independently.

### 6.2 OWASP CSRF Prevention Cheat Sheet

**Source:** https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html

Points used:

- **Origin/Referer verification** with a defined fallback order is the primary defence for state-changing requests. Origin is checked first; Referer is the fallback because it is more widely sent but less reliable.
- **Never allowlist `Origin: null`.** A `null` origin comes from sandboxed iframes, `file://`, and some redirect chains — it is attacker-reachable.
- **Fetch Metadata** (`Sec-Fetch-Site`) is recommended as a *strengthening* signal. It cannot be set by page script, so it resists the cases where Origin is absent. It is not a replacement: older clients do not send it.
- **A custom request header** (e.g. `X-Requested-With`) is a valid CSRF defence for AJAX because a cross-origin page cannot set a custom header without a CORS preflight.
- **SameSite cookies are a defence-in-depth measure, not a primary one** — they do not cover all browsers or all flows.
- **CAPTCHA is not a CSRF defence.** It solves a different problem.

**Relevance.** Both bridges implement Origin → Referer. Neither reads `Sec-Fetch-Site` (F-6). The Astro storefront's `x-nvoos-form-origin` header is correctly characterised as a signal, not the gate.

### 6.3 OWASP ASVS 5.0.0

**Source:** https://owasp.org/www-project-application-security-verification-standard/

- Version **5.0.0**, published **2025-05-30**.
- Requirement identifiers use the form `v5.0.0-<chapter>.<section>.<requirement>`.

**Relevance.** Not a certification target in this proposal; used as the vocabulary for mapping the ladder when the core is extracted, so that each gate cites a requirement rather than a convention.

### 6.4 Cloudflare Turnstile — server-side validation

**Source:** https://developers.cloudflare.com/turnstile/get-started/server-side-validation/

Specifics used:

- The token is at most **2,048 characters**; validate the length before the call.
- The token is **valid for 300 seconds** and is **single-use**.
- Siteverify accepts `secret`, `response`, `remoteip`, and `idempotency_key`.
- Documented error codes include `timeout-or-duplicate` (expired or already redeemed) and `internal-error` (retryable).
- Verify the returned **`action`** and **`hostname`** match what you issued; do not trust a bare `success: true`.
- **Fail closed** on network error.
- The call must be **backend only** — never from the browser, because the secret would be exposed.

**Relevance.** Both bridges pin action + hostname and fail closed — the two checks most often omitted. Neither passes `idempotency_key` to siteverify, and neither validates the 2,048-character bound before the request. Both are core-level fixes.

### 6.5 IETF `Idempotency-Key` (draft-09, 2026-11)

**Source:** https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/

Specifics used:

- The header is `Idempotency-Key`; a **UUID is the recommended value**.
- The server should retain a **fingerprint of the request payload**, so that a reused key with a *different* payload is detectable rather than silently returning the first result.
- Status semantics: **400** for a missing or malformed key where one is required; **409** for a concurrent request still in flight under the same key; **422** for a reused key with a different payload.
- Keys should be **validated** (length, character set) and may be **composited** with a tenant or endpoint identifier to avoid cross-endpoint collisions.

**Relevance.** The Astro Bridge implements the semantics (fingerprint + 10-minute window) but carries the key as a **body field**, not a header. That is defensible for a same-origin HTML form — a header is awkward when the client is a plain `<form>` — but the core should accept both and prefer the header when present. The 400/409/422 distinctions are not currently implemented in either product.

### 6.6 IETF `RateLimit` (draft-12, 2026-11)

**Source:** https://datatracker.ietf.org/doc/draft-ietf-httpapi-ratelimit-headers/

Specifics used:

- Response fields: **`RateLimit-Policy`** (the policy that applied — quota, window, partition key), **`RateLimit`** (the current state — remaining quota, reset), and a partition identifier.
- Policy parameters use the `q`, `qu`, `w`, `pk` forms; state uses `a`, `w`, `pk`, `c`.
- Problem types for rejection include **`quota-exceeded`**, **`temporary-reduced-capacity`**, and **`abnormal-usage-detected`**.
- Where the client is a browser or a simple client, prefer **`Retry-After`** (delay-seconds) alongside the structured fields.

**Relevance.** Neither bridge emits any of this (F-5). A 429 with no `Retry-After` is undebuggable from the client side, which turns a correct rejection into a support ticket.

### 6.7 GitHub webhook signature validation

**Source:** https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries

Specifics used:

- Header: **`X-Hub-Signature-256`**, value prefixed **`sha256=`**.
- The HMAC is computed over the **raw request body**, treated as **UTF-8** — not over a re-serialised JSON object, which would change key order and whitespace.
- Comparison must be **constant-time** (`hash_equals`).
- GitHub publishes a **test vector**: secret `It's a Secret to Everybody`, payload `Hello, World!` → signature `757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17`.

**Relevance.** The Forge Bridge signs its outbound rebuild dispatch with `X-Forge-Signature: sha256=…`, which is the same construction. Adopting GitHub's published test vector as a unit test makes the signing implementation verifiable against an external oracle rather than against itself — the same principle as the §6.4 fixture oracle in the proposal.

---

## 7. Industry comparables

### 7.1 Netlify Forms

**Source:** https://docs.netlify.com/manage/forms/setup/

- Form detection happens at **build time**: a form is registered when the deployed HTML contains a `form` element with a `name` (or `data-netlify`).
- A **hidden `form-name` input** must be present in the POST body when the form is submitted via JavaScript or to a different path.
- JavaScript submissions must be **URL-encoded**, not `multipart/form-data` — a documented constraint that surprises people.
- Submissions are capped at **8 MB**.

**Relevance.** Two lessons. First, *build-time registration* is a contract the static site and the backend must agree on — the forge's form resolution (`resolve_jfb_form_id()`, `elementor_has_form()`) is the equivalent, and it is the right shape. Second, `form-name` as a **reserved carrier** is exactly why both bridges maintain a `RESERVED_KEYS` list; the shared core should treat reserved-carrier handling as part of the contract, not an adapter detail.

### 7.2 Next.js Incremental Static Regeneration

**Source:** https://nextjs.org/docs/app/guides/incremental-static-regeneration

- `revalidate` (time-based), `revalidatePath`, and `revalidateTag` (on-demand).
- Response header **`x-nextjs-cache`** with values `HIT`, `STALE`, `MISS`, `REVALIDATED`.
- The documented caveat: with multiple instances, a revalidation on one instance does **not** invalidate the others' caches. In multi-instance deployments the pattern requires a shared cache.

**Relevance.** This is the direct precedent for the Forge Bridge's rebuild webhook and the optional revalidate endpoint. The multi-instance caveat is the one that bites: the bridge fires one webhook, but a horizontally-scaled front end may serve stale content from instances that never saw the revalidation. The bridge's tag-based payload is the right primitive; the *deployment topology* is the customer's obligation, and the docs should say so explicitly rather than implying the webhook is a guarantee.

### 7.3 The products' own published statements

**Source:** `plugins/nvoos-forge-bridge/readme.txt` (stable tag 0.3.4) and `plugins/nvoos-forge-bridge/README.md`, read directly.

Two statements are load-bearing for this proposal and are quoted rather than paraphrased, because they bound what the free product is allowed to become:

1. **Standalone positioning.** *"NV oOS Forge Bridge is the WordPress half of a CMS-to-CI rebuild loop, and it works standalone. … Any pipeline that can consume a GitHub `repository_dispatch` (or a signed webhook) is a valid counterpart — GitHub Actions, Netlify, Vercel, or a custom CI — including the NV oOS Astro Forge generator, which uses this plugin as its reference bridge."*
   → The Astro Forge is one of several valid counterparts, not the product the plugin exists to sell. Option A (Astro as the paid tier) contradicts this sentence.

2. **The storage boundary.** *"…dispatches them to the NATIVE handler (JetFormBuilder's form processor or Elementor Pro's form ajax handler), so validation, storage, mail, and post-submit actions run exactly as on WordPress — the plugin never reimplements form handling."*
   → The free product has already told its entire install base that it does not own storage. A bridge-owned inbox on the forge side (option D) is a *new* capability, not a completion of one, which is precisely why it can be paid without violating G5.

Both statements are public, indexed, and quoted in the wp.org listing. Changing either is a positioning change that would be visible to reviewers and existing users, not an internal refactor.

### 7.4 What the comparables imply for pricing

Both Netlify Forms and Next.js position form handling as a **feature of a hosting/runtime product**, not a standalone purchase. That is the market the Astro Bridge occupies: the form submission surface is an argument for the runtime, not a product. It reinforces the proposal's §8 conclusion — the forge audience is a referral channel, and the storefront runtime is the product.

---

## 8. Sources

| # | Source | Used for |
|---|---|---|
| 1 | https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/ | G1, G5, G6, G8, G11, G17 |
| 2 | https://dev.to/rebel_studios/how-to-structure-a-freemium-wordpress-plugin-that-passes-wporg-review-2hlf | two-plugin freemium structure |
| 3 | https://www.gnu.org/licenses/license-list.html | MIT / Apache-2.0 / proprietary compatibility |
| 4 | https://www.gnu.org/licenses/gpl-faq.html | combined vs aggregate work; plugin derivative position; GPLv3 §7 |
| 5 | https://en.wikipedia.org/wiki/Open-core_model | open-core definition |
| 6 | https://handbook.opencoreventures.com/how-we-work/open-core | open-core operating requirements |
| 7 | https://ossalt.com/guides/open-core-vs-source-available-business-models-2026 | AGPL + commercial as the proven structure |
| 8 | https://repoloot.com/guides/open-core-business-model | standalone-core requirement; CLA friction |
| 9 | https://userpilot.com/blog/freemium-to-premium/ | 3.7% average; 2.1% → 7.4% |
| 10 | https://freemius.com/blog/increase-freemium-upgrades-wordpress-plugin-theme/ | feature-gating economics; PLG uplift |
| 11 | https://jakeinsight.com/side-income/2026-03-30-recurring-revenue-from-wordpress-plugin-developmen/ | 1–3% early plugin conversion |
| 12 | https://owasp.org/www-project-automated-threats-to-web-applications/ | automated-threat framing |
| 13 | https://owasp.org/www-project-application-security-verification-standard/ | ASVS 5.0.0, ID format |
| 14 | https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html | Origin/Referer, `null`, Sec-Fetch-Site, custom header, CAPTCHA-not-CSRF |
| 15 | https://developers.cloudflare.com/turnstile/get-started/server-side-validation/ | token 2,048 chars / 300 s / single-use; siteverify params; error codes; fail closed |
| 16 | https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/ | `Idempotency-Key` draft-09; fingerprint; 400/409/422 |
| 17 | https://datatracker.ietf.org/doc/draft-ietf-httpapi-ratelimit-headers/ | `RateLimit`/`RateLimit-Policy`; problem types; `Retry-After` |
| 18 | https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries | `X-Hub-Signature-256`; raw-body HMAC; test vector |
| 19 | https://docs.netlify.com/manage/forms/setup/ | build-time registration; hidden `form-name`; URL-encoded; 8 MB |
| 20 | https://nextjs.org/docs/app/guides/incremental-static-regeneration | `revalidate*`; `x-nextjs-cache`; multi-instance caveat |

**Not used:** the ICO data-minimisation guidance page was attempted for the hashed-IP rationale but returns a Cloudflare 403 to non-browser clients; the point is carried by the implementation (IP stored hashed) and by GDPR Art. 5(1)(c) generally, without quoting the ICO.
