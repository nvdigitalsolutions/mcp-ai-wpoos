# Proposal 171 — Bridge Product Architecture: Forge Bridge, Astro Bridge, and the Shared Ingress Contract

**Status:** ✅ ACCEPTED 2026-11-29 — architecture and all ten owner decisions approved (§0.2); implementation not started
**Date:** 2026-11-29
**Relates to:** Proposal 092 (Astro storefront — the licensing split this proposal inherits) · 096 (Astro Forge generator) · 114 §3.9 (form bridge origin) · 138 (form email delivery — `bridge` vs `direct`) · 145 (OKF core extraction — the relicensing precedent) · 146 (Turnstile across both form paths) · 104/105/107/110/112 (bridge runtime surfaces) · 135 (managed tier) · 143 (Service Exchange) · 150 (WiFi — the `bin/check-domain-purity.php` gate this proposal reuses) · ADR 001 (`docs/project/architecture-decisions/ADR_001_module_boundaries.md`) · Skills: `mcp-ai-wpoos-astro-forge`, `mcp-ai-wpoos-astro-storefront`, `mcp-ai-wpoos-wporg-submission`
**Author:** NV oOS coding agent (Zed)
**Research companion:** [`171-bridge-product-architecture-research.md`](./171-bridge-product-architecture-research.md)
**Implementation plan:** [`171-bridge-product-architecture-implementation-plan.md`](./171-bridge-product-architecture-implementation-plan.md)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **The Forge Bridge stays free, GPLv3, and standalone on WordPress.org.** Everything it does today — rebuild webhook, preview tokens, form bridge, redirects export, health — stays free forever. | No licence check, no Pro gate, no expiry, no quota, and no upsell inside any working surface. Satisfies wp.org G5 outright. |
| D-2 | **The Astro Bridge is a separate product, not a Forge Bridge edition.** Different buyer, runtime, licence, and distribution channel. | §4. Both artefacts keep their own version numbers, release cadence, and update channel. |
| D-3 | **The bridges converge on an ingress *contract* and diverge on *storage*.** Storage is host-owned: dispatch into a native form plugin's store when one exists (Forge); own a private CPT when none does (Astro). | §2.2, §3.2. The bridge is never a second inbox in a host that already has one. |
| D-4 | **Parity is bidirectional, not one-way.** Forge must adopt idempotency and a body-size cap; Astro must adopt the trusted-proxy gate. Neither product is "behind" the other overall. | §3.3 findings F-1…F-5. Both get fixes in the same release wave. |
| D-5 | **Extract `lib/forms-core/` (MIT)** — the pure gate ladder, payload normalisation, captcha verification, rate-limit policy, and idempotency contract. | §6. WordPress-free by construction (`bin/check-domain-purity.php` enforces it), consumed by both products through thin adapters. |
| D-6 | **No GPL code in the proprietary artefact; no proprietary code in the GPL artefact.** | `bin/check-license-boundary.sh` already asserts directionality; it gains `lib/forms-core/` as a declared MIT root. |
| D-7 | **Security is never a paid feature.** The gate ladder is byte-identical in both products. Monetisation is capacity and host-side workflow, never protection. | §8.3. This is the line that keeps the free product honest and the paid product defensible. |
| D-8 | **The forge audience is monetised only through an *additive* paid sibling** (`nvoos-forge-pro`: host-side inbox, export, fan-out, multi-target dispatch), if it is built at all — never by moving an existing free guard behind a paywall. | §4.3 option D, deferred by OQ-1. |
| D-9 | **The Astro Bridge never delivers updates through the wp.org-hosted plugin.** Each artefact updates from its own channel. | wp.org G8. §7.2. |
| D-10 | **The Astro Bridge keeps its own `nvoos_submission` CPT** rather than adding a JetFormBuilder/Elementor dependency to a headless storefront. | §2.2. The CPT is the storefront's own store of record. |
| D-11 | **The audit hook is unified** as `nvoos_bridge_form_submission`, with `nvoos_forge_bridge_form_submission` and `nvoos_astro_bridge_form_submission` retained as aliases. | §3.3 F-4. Existing customer integrations keep working; new integrations have one name. |
| D-12 | **The shared core ships as a Composer path package**, vendored into the Forge Bridge build. | WordPress.org installs cannot run Composer, so `vendor/` must ship pre-built. The wp.org rule forbids *serving updates* from elsewhere (G8), not bundling a library (G1 allows GPL-compatible dependencies). |
| D-13 | **Turnstile stays optional in both products.** The ladder must be correct with captcha disabled. | This is what makes F-1 (spoofable rate-limit key) matter: with captcha off, the rate limit is the only volumetric control. |
| D-14 | **Proposal number 171** — 170 is the highest existing entry. | Verified by directory listing. |

### 0.2 Owner decisions — all accepted 2026-11-29

Ten questions were raised in the draft. The owner accepted every recommendation on
2026-11-29; the table records the decision taken so the implementation plan can
proceed without a further round-trip. The "Applies at" column says which phase is
gated by it — none of them gates Phase 0 or Phase 1.

| # | Question | Decision (2026-11-29) | Why | Applies at |
|---|---|---|---|---|
| OQ-1 | **Does `nvoos-forge-pro` exist at all?** | **Deferred — not in this scope.** Revisit at ≥2,000 active wp.org installs. | A form-bridge sibling has a small ticket ceiling and a support-hungry audience (every forged site has a different host). The forge audience monetises better through the Astro/storefront and managed tiers, where the buyer already has a budget line. | Phase 3 |
| OQ-2 | **Astro Bridge pricing tiers and names** | **Capacity-based tiers:** Single site / **Studio** (5) / **Agency** (25), plus the **Managed** runtime as a separate subscription. No feature tiers. | Capacity tiers do not create G5 pressure and do not force a feature-support matrix. Feature tiers on a bridge produce exactly the "why is this Pro?" forum thread the wp.org guidelines are designed to prevent. | Phase 3 |
| OQ-3 | **CLA or DCO for `forms-core`?** | **DCO. No CLA.** | A CLA is the single most common source of open-core community friction (research §4.3). DCO keeps contribution cost near zero and the relicensing question academic, because NV owns the tree. | Phase 1 |
| OQ-4 | **Where does `forms-core` live long-term?** | **Monorepo `lib/forms-core/`.** Subtree split only if a third consumer appears. | Proposal 145's lesson: a split package costs real money in release plumbing for a benefit that is speculative until there is a second external consumer. | Phase 0 |
| OQ-5 | **Should the Astro Bridge offer a "store to CPT" mode for hosts that *do* have JetFormBuilder?** | **No.** | A second inbox is a defect, not a feature (§2.2). If a host has a native store, they are a Forge Bridge customer. | Phase 1 |
| OQ-6 | **Free tier for the Astro Bridge?** | **No free tier.** A time-limited full-feature trial only, if the store supports it. | A free *storefront runtime* is a hosting commitment, not a distribution asset. Different economics from a wp.org plugin. | Phase 3 |
| OQ-7 | **Retire the `funiq/v1` route alias?** | **Keep until 2.0.** | Live storefronts consume it. Removal is a breaking change with no revenue upside. | Phase 2 |
| OQ-8 | **Support boundary for Forge Bridge form users** | **Docs + community forum only.** No ticket entitlement. | The plugin is free and GPL. A per-site debugging commitment on a free artefact is the fastest route to a negative-margin product. | Phase 3 |
| OQ-9 | **Which licensing / update vendor for the Astro Bridge?** (EDD · Freemius · Lemon Squeezy) | **Freemius or Lemon Squeezy** — both conform; **EDD excluded** unless it can express capacity-only entitlements. The final pick between the two is an execution choice made in Phase 3 against two hard filters: (a) can the vendor express **capacity-only** entitlements (site count) rather than feature flags, and (b) does its update client live entirely inside the Astro Bridge with **no call reachable from the Forge Bridge**. | This is the one decision that can silently break wp.org G8 if it is got wrong, so it needs a recorded choice rather than an implementation detail. | Phase 3 |
| OQ-10 | **The actual price points and trial length** (§8 sets the structure, not the numbers) | **$99 / $249 / $599 per year** (Single site / Studio / Agency), Managed quoted. Trial: **14 days, full-feature.** Treated as a launch bracket to check against live competitor pricing in Phase 3, not a frozen commitment. | The structure in OQ-2 is what protects compliance and support cost; the numbers are pure market positioning and should be set against live competitor pricing at launch. | Phase 3 |

---

## 1. Problem Statement

Two plugins sit on the same problem boundary and answer it two different ways.

| | **Forge Bridge** | **Astro Bridge** |
|---|---|---|
| Path | `plugins/nvoos-forge-bridge/` | `addons/nvoos-astro-bridge/` |
| Version | 0.3.4 | 1.2.0 |
| Licence | GPLv3 or later | Proprietary PHP · `src/` MIT (092 Q8) |
| Distribution | WordPress.org (readme.txt, 18-point sign-off) | Off-site, licensed |
| Audience | A WordPress site that was *rebuilt* as a static Astro site | A headless Astro storefront running against WordPress + WooCommerce |
| Form endpoint | `nvoos-forge/v1/forms/submit` | `funiq/v1/forms/submit` + `nvoos-commerce/v1/forms/submit` |
| Form storage | **Dispatches into the native form plugin** (JetFormBuilder, Elementor Pro) | **Owns a private `nvoos_submission` CPT** |
| Gate-ladder size | ~320 lines (`class-nvoos-forge-bridge-forms.php`, 1,073 total) | ~315 lines (`FormsController.php`, 912 total) |

Two questions follow, and they are the same question asked from two directions: **what should be shared, and what should be sold?**

1. **Do the form enhancements from the Forge Bridge need to be ported to the Astro Bridge, so submissions land in the WordPress CMS?** *(Note on the premise: the Forge Bridge lives at `plugins/`, not `addons/` — the directory split is itself part of the licensing story, not an accident.)*
2. **Should the Astro Bridge be the paid add-on / paid version of the Forge Bridge?**

The first question is directional and, on inspection, **wrong in both directions**. The Astro Bridge already stores submissions in WordPress (shipped in 1.2.0: private CPT, admin list table, read-only meta box, notification mail with visitor `Reply-To`). What it does *not* have is the Forge Bridge's trusted-proxy gate — which means the rate limiter it does have is advisory. Meanwhile the Forge Bridge lacks the Astro Bridge's idempotency window and body-size cap. The two implementations of the *same* security ladder have already diverged on the one detail that decides whether a control is enforceable. That is not a porting task; it is a structural finding.

The second question has a clean answer, but the reasoning matters more than the answer, because it determines what gets built for the next two years.

> **Thesis.** A bridge is a *protocol boundary*, not an inbox, and not a storefront. Its durable asset is the **ingress contract** — the ordered ladder of cheap, independently-failing checks between an anonymous public POST and a privileged WordPress write. That contract is security-critical, must be identical everywhere, and must be free.
>
> Everything *around* the contract is host policy and commercial surface: where the entry is stored, who is notified, what the storefront costs.
>
> So: **share the ladder, never the storage. Give away the contract, sell the runtime.** Pricing the Astro Bridge as a Forge Bridge upgrade would sell the wrong asset (a storefront runtime) to the wrong buyer (a form-bridge installer) through the wrong channel (a GPL distribution), and would put a proprietary tree one filter away from a GPL artefact whose entire wp.org value is that it contains no proprietary code.

---

## 2. What each bridge actually is

### 2.1 The Forge Bridge — a protocol shim

The Forge Bridge exists because a *rebuilt* site is not a *foreign* site. The WordPress install is still there; the native form plugin is still there; the entries table the client already reads is still there. The static front end simply cannot reach PHP. The bridge's job is to be the reachable edge that hands the submission **back to the plugin that was always going to own it**:

```text
Static Astro form  →  POST nvoos-forge/v1/forms/submit
                        ├── gate ladder (origin → IP → rate → honeypot → timestamp → captcha → caps)
                        ├── sanitize payload
                        ├── resolve form id (JetFormBuilder by title / Elementor by id+post)
                        └── dispatch via the plugin's own handler
                                └── JetFormBuilder records  /  Elementor submissions
```

Consequences, all deliberate:

- **No bridge-owned CPT, no bridge-owned inbox.** `grep` for `wp_insert_post` across `plugins/nvoos-forge-bridge/` returns only test setup. There is no form-submissions post type.
- **No bridge-owned notification mail.** The native plugin's notification pipeline runs, with its own templates and its own routing.
- **The bridge is stateless apart from two transients** (the rate counter and, where configured, the preview-token store).
- **The form id is resolved, not trusted.** `resolve_jfb_form_id()` and `elementor_has_form()` check that the target is public and real before dispatch.
- **The boundary is a published promise.** The wp.org readme states that submissions are dispatched "so validation, storage, mail, and post-submit actions run exactly as on WordPress — **the plugin never reimplements form handling**." D-3 is therefore not a new policy imposed on the free product; it is what the free product already told 100% of its users it does. Adding a bridge-owned inbox would break that promise.

That is the correct architecture *for that host*. A Forge Bridge that also stored entries would create a second inbox in a site that already has one — two places to look, two retention policies, two export paths, and a guaranteed "the entry is missing" support ticket that is really a "you looked in the wrong table" ticket.

### 2.2 The Astro Bridge — a store of record

The Astro Bridge exists because a *headless* site has no form plugin to hand off to. `examples/nvoos-astro-velocity/src/pages/forms/submit.ts` posts to the bridge; there is no JetFormBuilder form, no Elementor widget, no `e_submissions` table. If the bridge does not store the entry, the entry is gone.

So the Astro Bridge owns storage, and 1.2.0 gave it a real one:

- `nvoos_submission` CPT (name chosen at 20 characters — the 21-character `nvoos_form_submission` silently failed registration), `show_in_rest: false`, `create_posts: do_not_allow`, capabilities mapped to `manage_astro`.
- Admin list table + read-only meta box under the Astro CMS menu.
- `wp_mail` notification with the visitor's address as `Reply-To`.
- IP stored **hashed**, not raw.
- Retention and deletion handled in `uninstall.php`.

That is also correct — for that host. Which produces the rule:

> **D-3 restated operationally:** choose storage by asking *"does the host already have a store of record for this event?"* If yes, dispatch. If no, own one. Never both.

```mermaid
flowchart TD
    A[Anonymous POST] --> B[Ingress contract]
    B --> C{Native form store exists?}
    C -->|yes| D[Forge adapter]
    D --> E[Native entries]
    C -->|no| F[Astro adapter]
    F --> G[nvoos_submission CPT]
    B -.-> H[MIT forms-core]
    H -.-> D
    H -.-> F
```

---

## 3. Question 1 — the parity audit

### 3.1 Method

Both controllers were read end-to-end and compared line by line: constants, method shapes, ordering of checks, response envelopes, and failure modes. The comparison is not "does each check exist" but "does each check *hold*" — a control that can be keyed by an attacker-controlled value is present in the source and absent in effect.

### 3.2 The ladder, side by side

| # | Control | Forge 0.3.4 | Astro 1.2.0 | Status |
|---|---|---|---|---|
| 1 | Endpoint disabled ⇒ 404 | ✅ setting | ✅ setting | parity |
| 2 | JSON **and** form-encoded accepted | ✅ `is_json_request()` | ✅ | parity |
| 3 | Origin allowlist (Origin → Referer fallback) | ✅ | ✅ | parity |
| 4 | No-JS redirect target pinned to allowlisted origin | ✅ `_redirect` | ✅ `?sent=1` / `?error=1` | parity |
| 5 | **Trusted-proxy gate before honouring forwarding headers** | ✅ `nvoos_forge_bridge_trusted_proxies`, **empty by default** | ❌ unconditional `X-Nvoos-Client-IP` and `X-Forwarded-For` | **F-1 (Astro)** |
| 6 | Per-IP rate limit 5 / 600 s | ✅ | ✅ *but keyed by a spoofable value* | **F-1** |
| 7 | Honeypot ⇒ silent success | ✅ | ✅ | parity |
| 8 | Timestamp window 2 h | ✅ | ✅ | parity |
| 9 | Turnstile: action + hostname pinned, fail closed | ✅ | ✅ | parity |
| 10 | Field caps 100 / 10,000 chars | ✅ | ✅ | parity |
| 11 | **Request body size cap** | ❌ | ✅ 256 KB | **F-3 (Forge)** |
| 12 | **Idempotency / retry dedupe** | ❌ | ✅ body `idempotency_key`, 10-min window | **F-2 (Forge)** |
| 13 | Storage | native dispatch | private CPT | *by design (D-3)* |
| 14 | Admin notification | native plugin | `wp_mail` + visitor `Reply-To` | *by design (D-3)* |
| 15 | Audit hook | `nvoos_forge_bridge_form_submission( status, form, origin, ip )` | `nvoos_astro_bridge_form_submission( … )` | **F-4** |
| 16 | Rate-limit signalling to the client | none | none | **F-5 (both)** |
| 17 | `Sec-Fetch-Site` as a third origin signal | ❌ | ❌ | **F-6 (both)** |

### 3.3 Findings

**F-1 — The Astro Bridge's rate limit is keyed by an attacker-controlled value (P1).**
`FormsController::client_ip()` accepts `X-Nvoos-Client-IP` from *any* caller, then falls back to the rightmost valid `X-Forwarded-For` hop, without checking `REMOTE_ADDR` against a trusted-proxy list. Rotating one header per request defeats the 5/600 s bucket entirely; pinning the header to a third-party address moves the caller's traffic into someone else's bucket. The code comment records this as an accepted trade-off ("a spoofed value only moves the caller into another bucket, while the spam ladder and the app's own throttle still run") — which is true **only while Turnstile is enabled**, and Turnstile is optional in both products (D-13).

The Forge Bridge already solved this: forwarding headers are ignored unless the direct peer is in `nvoos_forge_bridge_trusted_proxies`, and the chain is walked right-to-left stopping at the first untrusted hop. Porting that gate is a ~110-line net addition (`ip_in_list()` + `ip_in_cidr()` + the trust branch in `client_ip()`) and is the single highest-value action in this proposal.

**F-2 — The Forge Bridge has no idempotency (P2).**
A browser retry, a double-tap, or a flaky connection re-dispatches into the native handler and produces a duplicate entry in the client's store — the one place they will actually notice. The Astro Bridge has the fix (`find_by_idempotency()`, 10-minute window, payload fingerprint). Port it.

**F-3 — The Forge Bridge has no request body cap (P2).**
`MAX_FIELDS`/`MAX_FIELD_LENGTH` bound the *sanitised* payload but not the *read*. A 50 MB body is parsed before any cap applies. The Astro Bridge caps at 256 KB (`MAX_BODY_BYTES`).

**F-4 — The audit hook shape drifted (P3).**
Two names, two argument orders. Any customer writing an audit/analytics integration must special-case the product. Unify per D-11.

**F-5 — Neither product emits rate-limit feedback (P3).**
429 with no `Retry-After`, no `RateLimit`/`RateLimit-Policy` headers. The IETF `RateLimit` draft (research §6.6) gives a settled vocabulary for exactly this, and `Retry-After` is the interoperable minimum. Cheap, and it turns a mysterious failure into a debuggable one.

**F-6 — Neither product reads `Sec-Fetch-Site` (P3).**
The OWASP CSRF guidance treats Origin/Referer verification as primary and Fetch Metadata as a strengthening signal. Additive only; never a replacement for the allowlist.

### 3.4 Why this table argues for D-5

Six findings, two of them material, across two implementations of the same ~320-line ladder, written by the same author within months of each other. Neither is negligent. This is what *duplication of security-critical logic* looks like in practice: the checks that are easy to copy get copied; the checks that require a judgement call (proxy trust, body cap) get decided once and forgotten on the other side.

The proposed answer is not "review harder". It is: **one implementation, two adapters, one test suite, and a gate that fails the build when the two verdicts differ.**

---

## 4. Question 2 — should the Astro Bridge be the paid version of the Forge Bridge?

### 4.1 Options

| Criterion | **A** Astro Bridge as Forge's paid tier | **B** Separate products | **C** Merge into one GPL product | **D** Forge free + `nvoos-forge-pro` paid sibling |
|---|---|---|---|---|
| wp.org **G5** (no locked/paywalled/expiring functionality) | **Fails** — a licence gate would sit in code shipped inside the free wp.org artefact | Passes — the free artefact has no gate and no paid code | Passes | Passes if the paid artefact is a *separate* download |
| wp.org **G6** (no fake service / no moving code out to justify a fee) | **Fails** if the gate is in the free build | Passes | Passes | Passes |
| GPL derivative scope | **Risk** — one combined program with a GPL host (research §3.2) | Clean — two programs, HTTP boundary | Clean | Clean |
| Buyer fit | Poor — a storefront operator is not a form-bridge installer | **Best** | Poor | Good |
| Support blast radius | **Wide** — every free install becomes a potential paid-support ticket | Narrow | Wide | Medium |
| Revenue ceiling | Low (add-on ticket) | **High** (runtime + managed + services) | **Zero** | Medium |
| Engineering cost | High — two licence regimes, one tree | Medium | Low | Medium |
| Contradicts shipped positioning | **Yes** — the Forge Bridge readme says it is standalone and Forge is not required | No | No | No |
| **Verdict** | **Reject** | **Recommend** | **Reject** | **Defer (OQ-1)** |

### 4.2 Why option A fails, concretely

1. **It is trialware by construction.** G5 forbids "functionality that is locked, disabled, or expires" in a wp.org-distributed plugin. A paid tier for the same plugin means either (a) the gate ships in the free build, or (b) the free build is a crippled fork of the paid build. Both are the exact pattern the guideline names. The documented safe structure is *two plugins*: free contains zero paid code, and the paid product is a separate artefact that hooks in (research §2.7).
2. **G6 closes the escape hatch.** "Move the code to our server and call it a service" is named and prohibited. So "the storefront is the paid service and the bridge is the free client" only works if the *storefront* is genuinely a different thing — which it is (option B) — and not if the free client is a thin front for a paid capability it could have implemented locally.
3. **The GPL/derivative question never gets asked under A.** Two separate programs talking HTTP are, on any reading, an aggregate, not a combined work. One plugin holding both licences invites the question, and the wp.org reviewer is entitled to ask it. The repo's own position (Proposal 145) is that WordPress plugins inherit the GPL; a proprietary tree inside that plugin is indefensible.
4. **The positioning breaks.** The wp.org description opens: "NV oOS Forge Bridge is the WordPress half of a CMS-to-CI rebuild loop, **and it works standalone**. Any pipeline that can consume a GitHub `repository_dispatch` … is a valid counterpart — GitHub Actions, Netlify, Vercel, or a custom CI — including the NV oOS Astro Forge generator, which uses this plugin as its **reference bridge**." A paid Astro tier would make the free plugin the on-ramp to a product the free plugin explicitly says is one counterpart among many. That is not a funnel; it is an inconsistency a reviewer will read.
5. **The buyers are different people.** The Forge Bridge installer already has a working WordPress site and wants their existing forms to keep working. The Astro Bridge buyer is standing up a headless commerce front end and expects to pay for a runtime. Cross-selling between them is speculative; pricing them as one product makes both harder to sell.
6. **Support does not scale.** A free form bridge attracts per-site configuration questions (which form plugin, which host, which proxy). Attaching a storefront SLA to that population converts a low-cost free product into a high-cost obligation.

### 4.3 What option D is, if it is ever built

`nvoos-forge-pro` would be a **separate plugin** adding host-side capabilities the free bridge deliberately does not own:

- an inbox CPT for hosts with **no** native form plugin (the one legitimate "store" case on the forge side);
- CSV/JSON export and retention policy;
- fan-out to a webhook / CRM / Google Sheet alongside the native store;
- multi-target rebuild dispatch (several repos or several environments per content change).

None of these relocates an existing free guard. Each is a new capability, so G5 does not apply and the free product keeps its integrity. Deferred by OQ-1.

### 4.4 Recommended structure

```mermaid
flowchart LR
    subgraph Free["Free GPLv3 on wp.org"]
        FB[Forge Bridge]
    end
    subgraph Paid["Paid proprietary"]
        AB[Astro Bridge]
        MT[Managed runtime]
    end
    subgraph Core["MIT forms-core"]
        FC[Gate ladder]
    end
    FC --> FB
    FC --> AB
    AB --> MT
    FB -.-> FP[Forge Pro optional]
```

---

## 5. Licensing architecture

### 5.1 Per-artefact matrix

| Artefact | Path | Licence | Ships to wp.org | Contains | Rationale |
|---|---|---|---|---|---|
| Forge Bridge | `plugins/nvoos-forge-bridge/` | GPLv3+ | **Yes** | Free surface only | G1 requires GPL-compatible; GPLv3+ matches the base plugin |
| Astro Bridge (PHP) | `addons/nvoos-astro-bridge/includes/` | Proprietary | No | Commerce envelope, CPT, admin, checkout | 092 Q8: the storefront runtime is the commercial asset |
| Astro Bridge (SPA) | `addons/nvoos-astro-bridge/src/` | **MIT** (`src/LICENSE`) | No | Admin SPA, shipped inside the public MIT storefront | 092 Q8 carve-out; keeps the "every shipped byte is MIT" claim true for the storefront |
| Forms core | `lib/forms-core/` | **MIT** | Vendored into both | Gate ladder, normalisation, captcha, idempotency contract | Consumable by GPL *and* proprietary code, and by neither in reverse |
| Astro storefront | `examples/nvoos-astro-velocity/` | MIT | No | The headless front end | 092 |

### 5.2 Why MIT for the core, and what makes it legitimate

MIT is GPL-compatible (research §3.1), so MIT code may be included in a GPL work — the Forge Bridge direction is unproblematic. The reverse direction is the one that needs care: **GPL code cannot flow into an MIT package.** So the core must be MIT *by authorship and by construction*, not by relabelling:

- **No WordPress symbols.** No `apply_filters`, no `WP_Error`, no `__()`, no `ABSPATH`, no `sanitize_text_field`. Configuration arrives as plain arrays; verdicts leave as plain value objects.
- **No WordPress-derived code.** Anything copied out of the two controllers must be re-authored against the interface, not moved. In practice the ladder is already logic-only; the WP calls are all at the edges (settings reads, transients, `wp_remote_post`).
- **Enforced, not asserted.** `bin/check-domain-purity.php` (shipped with Proposal 150) already fails the build on WP symbols in a pure layer; `bin/check-license-boundary.sh` already asserts that MIT roots may be consumed by GPL *and* proprietary trees but never flow back. Both gates gain `lib/forms-core/`.

Proposal 145 is the precedent for the relicensing move itself: NV is the copyright holder, so relicensing is permitted prospectively, and already-distributed copies keep their existing grant.

### 5.3 The GPLv3 §7 seam (recorded, not relied upon)

GPLv3 §7 permits additional permissions over a defined interface, which is the mechanism by which a GPL core can legally support proprietary modules. This proposal does **not** need it: the Forge Bridge and the Astro Bridge are separate programs communicating over HTTP, and the shared core is MIT in both directions. It is recorded here so that a future decision to ship a proprietary add-on *inside* the Forge Bridge has a documented starting point — and a documented warning that it would be a different, harder legal posture than the one proposed.

---

## 6. The shared core: `lib/forms-core/`

### 6.1 What moves, what stays

| Concern | Moves to core | Stays in the adapter |
|---|---|---|
| Origin resolution (Origin → Referer) + allowlist match | ✅ | — |
| Forwarding-header trust decision (given peer + trusted list) | ✅ | source of the trusted list |
| Rate-limit policy (window, max, key derivation) | ✅ | storage of the counter (transient / APCu / Redis) |
| Honeypot detection | ✅ | which field is the honeypot |
| Timestamp window | ✅ | — |
| Field caps + value normalisation + sanitisation | ✅ | — |
| Captcha verification (HTTP call, response parsing, action + hostname pinning) | ✅ | HTTP transport, secret storage |
| Idempotency semantics (fingerprint, window, duplicate verdict) | ✅ | the lookup/store |
| Response envelope (`ok`, `code`, `status`, `redirect`) | ✅ | rendering |
| **Storage of the entry** | ❌ | ✅ |
| **Notification mail** | ❌ | ✅ |
| **Redirect URL validation against host policy** | ❌ | ✅ |
| Settings UI, nonces, capability checks | ❌ | ✅ |

The rule of thumb: **the core decides; the adapter persists, renders, and authorises.**

### 6.2 Layout

```text
lib/forms-core/
├── composer.json                 # name: nvoos/forms-core · license: MIT · type: library
├── LICENSE                       # MIT
├── README.md
└── src/
    ├── Config/IngressConfig.php          # immutable: origins, caps, windows, captcha mode
    ├── Http/RequestSnapshot.php          # method, headers, body bytes, peer address
    ├── Http/Verdict.php                  # allowed | rejected(code) | discarded | redirect
    ├── Gate/
    │   ├── GateLadder.php                # ordered evaluation, first-failure short-circuit
    │   ├── OriginGate.php
    │   ├── ProxyTrustGate.php
    │   ├── RateLimitGate.php
    │   ├── HoneypotGate.php
    │   ├── TimestampGate.php
    │   ├── CaptchaGate.php
    │   └── CapGate.php
    ├── Payload/FieldNormalizer.php       # reserved carriers, bracket expansion, caps
    ├── Captcha/TurnstileVerifier.php     # action + hostname pinning, fail closed
    ├── Idempotency/Fingerprint.php       # canonical hash of form + fields
    └── Port/
        ├── RateLimitStore.php
        ├── IdempotencyStore.php
        ├── CaptchaTransport.php
        └── Clock.php
```

### 6.3 Adapter contract (illustrative)

```php
// Free (Forge) — dispatch into the native store.
final class NativeDispatchSink implements SubmissionSink {
    public function accept( NormalizedSubmission $s ): Accepted {
        $form_id = $this->resolve->formId( $s->form(), $s->postId() );
        return $this->dispatcher->dispatch( $form_id, $s->fields(), $s->page() );
    }
}

// Paid (Astro) — own the store of record.
final class CptSink implements SubmissionSink {
    public function accept( NormalizedSubmission $s ): Accepted {
        $id = $this->repository->create( $s, $this->hasher->hash( $s->ip() ) );
        $this->notifier->notify( $id, $s );
        return Accepted::withId( $id );
    }
}
```

Both controllers shrink to: build a `RequestSnapshot`, run the ladder, hand the verdict to a sink, render the envelope. The ~315 duplicated lines collapse to configuration plus one class each.

### 6.4 The oracle

The core's test suite is the conformance oracle: **the same fixture table runs against both adapters and must produce the same verdict.** This is the mechanism that prevents the next F-1 — a future divergence fails CI instead of shipping.

Fixtures to seed from the current behaviour (both suites already cover most of them):

- origin: allowlisted / non-allowlisted / `null` / absent with no referer;
- proxy: peer trusted + spoofed left hop / peer untrusted + spoofed header / multi-hop chain;
- rate: 5 in-window / 6th rejected / window expiry;
- honeypot filled / empty; timestamp fresh / stale / future;
- captcha: valid / timeout-or-duplicate / internal-error / action mismatch / hostname mismatch / disabled;
- caps: 100 fields / 101 fields / 10,000-char value / 10,001;
- body: 256 KB / 256 KB + 1;
- idempotency: same key + same payload / same key + different payload / expired window;
- redirect: same-origin path / absolute off-origin / protocol-relative.

### 6.5 Cost of deferring

If extraction slips, the acceptable interim is: **port F-1 into the Astro Bridge immediately, port F-2/F-3 into the Forge Bridge, and leave the rest duplicated.** That is ~80 lines of change and removes both material findings. Extraction can then be scheduled on its own merits rather than under pressure. The trigger to extract regardless is the first third consumer or the first divergence found in production.

---

## 7. Distribution and packaging

### 7.1 WordPress.org obligations for the Forge Bridge

| Guideline | Obligation | Current posture | Action |
|---|---|---|---|
| G1 — licence | GPL-compatible, complete source | GPLv3+ | none |
| G5 — no trialware | no locked, disabled, expiring, or quota-limited code; no sandbox-only APIs | satisfied by D-1 | keep a written rule: **no licence check may ever enter this plugin** |
| G6 — no fake service | do not move code out to justify a fee; licence validation only is permitted | satisfied | if `nvoos-forge-pro` is ever built (option D), it is a separate download |
| G8 — updates | do not serve updates from non-wp.org servers, and do not install premium versions from them | satisfied | the Forge Bridge must never be the update channel for the Astro Bridge (D-9) |
| G11 — admin | no dashboard hijacking; notices dismissible and scoped | satisfied | any upgrade notice is per-screen, dismissible, and never a modal |
| G17 — naming | slug may not begin with another product's term | `nvoos-forge-bridge` | do not create `nvoos-astro-bridge`-adjacent slugs on wp.org |
| External Services | disclose every third-party call | readme documents GitHub, Turnstile, revalidate endpoint | extend if the core adds a call |

**The one hard rule this proposal adds:** the word "Pro", "upgrade", or a licence field must not appear anywhere in a *rendered* Forge Bridge control. A link to the docs is fine; a locked row is not.

### 7.2 The Astro Bridge's channel

Off-site: EDD, Freemius, or Lemon Squeezy. The choice is operational, not architectural — the requirement is only that **licence validation and update delivery live in the Astro Bridge's own code**, never in the wp.org plugin. Freemius and Lemon Squeezy both support this; EDD requires more assembly. Record the choice in the implementation plan once made.

### 7.3 Packaging rules

- **One repo, two artefacts.** `bin/` gains a `build-bridge-artefacts` step that produces (a) `nvoos-forge-bridge.zip` with `lib/forms-core/` vendored under `vendor/nvoos/forms-core/` and the licence-boundary gate green, and (b) the Astro Bridge distribution with `src/` retaining its MIT header.
- **Version independence.** Shared-core changes can ship in either product without forcing the other. The core carries its own semver; each product declares a compatible range.
- **Packaging tri-sync.** The version appears in the plugin header, the constant, `readme.txt`'s `Stable tag`, and `package.json` for the Astro side — the existing tri-sync discipline applies unchanged.

---

## 8. Pricing and conversion

> All figures below are **published benchmarks**, not forecasts. They are included to bound expectations, not to justify a number.

### 8.1 The benchmarks

| Source | Figure |
|---|---|
| First Page Sage (2026) | average freemium conversion **3.7%** (range 2.6% EdTech → 5.8% RegTech) |
| Userpilot / Freemius (2026) | feature-gated freemium baseline **~2.1%**, up to **7.4%** with product-led tactics |
| OpenView (2025) | median B2B SaaS free-to-paid **~2.6%**; top quartile 5–8% |
| WordPress-plugin practitioner reporting (2026) | early-stage plugin conversion **1–3%** |

Read together: a wp.org plugin should be planned at **1–3%** until it has a product-led motion (in-product activation, a reason to hit the paid wall inside the first session). A storefront runtime sold to people who already have a budget line should beat that.

### 8.2 What this implies for the two products

**Do not price the Forge Bridge.** It is a distribution and credibility asset. At a 1–3% conversion assumption, a form-bridge add-on ticket converts a free asset into a support liability for a small ARR contribution. Its value is: it is on wp.org, it is trustworthy, it makes the NV name credible in the Astro ecosystem, and it is the reason an agency evaluating the Forge finds a working bridge instead of a gap.

**Price the Astro Bridge by capacity.** Single site / Studio (5) / Agency (25), plus a managed-runtime subscription. Capacity tiers avoid the feature-gating trap (G5 pressure, a support matrix per tier, "why is this Pro?" threads) and align the price with what the buyer is actually doing: running more storefronts.

**Never price a guard.** The gate ladder is identical in both products (D-7). If a future proposal gates `Turnstile`, `idempotency`, or the proxy-trust gate behind a paid tier, it undoes the entire compliance argument in §7.1 and the entire positioning argument in §4.2.

### 8.3 Illustrative arithmetic (not a forecast)

If the Forge Bridge reaches 2,000 active installs and 2% buy a $49/year sibling, that is ~$2,000/year gross against a per-site debugging obligation. If the same audience produces ten agency relationships that each run three storefronts on the Studio tier, the revenue is an order of magnitude larger for less support. **The forge audience is worth more as a referral channel than as a paid tier.** That is the substance of OQ-1's recommendation.

---

## 9. Standards conformance

Mapping each control to the standard that defines it. The point is not certification; it is that every guard has a named, current reference so the shared core is written against a spec rather than against the other product.

| Control | Standard / source | Current state | Gap |
|---|---|---|---|
| Origin/Referer verification, fallback ordering, `Origin: null` handling | OWASP CSRF Prevention Cheat Sheet (research §6.2) | both implement Origin → Referer | add an explicit test that literal `null` is rejected |
| Fetch Metadata as a strengthening signal | OWASP CSRF CS; `Sec-Fetch-Site` | absent | F-6 — additive |
| Custom header for AJAX CSRF | OWASP CSRF CS | `x-nvoos-form-origin` on the storefront path | document that it is a signal, not the gate |
| CAPTCHA server-side validation: token ≤ 2,048 chars, 300 s validity, single-use, `secret\|response\|remoteip\|idempotency_key`, `timeout-or-duplicate`, `internal-error`, verify `action` + `hostname`, fail closed, backend only | Cloudflare Turnstile server-side validation (research §6.4) | both pin action + hostname and fail closed | neither passes `idempotency_key` to siteverify; neither asserts the 2,048-char bound before the call |
| Retry dedupe semantics | IETF `Idempotency-Key` draft-09 (2026-11) (research §6.5) | Astro: body field + 10-min window; Forge: none | F-2; core accepts header **or** body field; adopt the draft's 400 / 409 / 422 distinctions |
| Rate-limit signalling | IETF `RateLimit` draft-12 (2026-11) (research §6.6) | neither | F-5 — emit `RateLimit-Policy`, `RateLimit`, and `Retry-After` |
| Webhook signature verification | GitHub webhook HMAC (`X-Hub-Signature-256`, `sha256=` prefix, UTF-8, constant-time) (research §6.7) | Forge uses `X-Forge-Signature: sha256=…` | adopt the GitHub **test vector** as a unit test (secret `It's a Secret to Everybody`, payload `Hello, World!` → `757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17`, **independently recomputed and confirmed**) |
| Application security verification baseline | OWASP ASVS 5.0.0 (2025-05-30) (research §6.3) | informal | map the ladder to the relevant ASVS chapters when the core is extracted |
| Threat framing | OWASP Automated Threats project | informal | forms are *misuse of valid functionality*, not exploitation — which is why a layered ladder beat a single CAPTCHA |

---

## 10. Risks

| # | Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|---|
| R-1 | A future product decision gates a free guard, breaking G5/G6 compliance | Medium | High | D-7 written into both readmes; a `bin/` check that greps the Forge Bridge for licence/expiry strings in rendered paths |
| R-2 | Core extraction silently changes behaviour in one product | Medium | High | §6.4 fixture oracle — verdict equality is a CI gate, not a review habit |
| R-3 | The Astro Bridge's IP spoofing (F-1) is exploited before the fix ships | Low | Medium | Prioritise F-1 to the next patch release; the L1 fix is under 120 lines and needs no extraction |
| R-4 | Two artefacts drift again after extraction | Medium | Medium | Shared core + the parity fixture table; core semver declared in both |
| R-5 | A proprietary tree accidentally enters a wp.org artefact | Low | **High** | `bin/check-license-boundary.sh` extended to `lib/forms-core/` and run in the packaging step |
| R-6 | MIT core is re-vendored by a competitor | Medium | Low | Accepted. MIT is the price of the dual-consumption property; the moat is the runtime, not the ladder |
| R-7 | Support load from free Forge Bridge users | High | Medium | OQ-8 boundary; docs-first; the bridge must stay self-diagnosing (the existing `/health` and `/gate` routes are the right pattern) |
| R-8 | Naming confusion between the two bridges | Medium | Low | Distinct slug families (`nvoos-forge-*` / `nvoos-astro-*`), distinct menus, explicit "which one do I need?" doc |

---

## 11. Non-goals

- **No merge of the two plugins.** Option C is rejected.
- **No CPT in the Forge Bridge.** Storage stays host-owned (D-3); the inbox case is option D, deferred.
- **No third-party form-plugin dependency in the Astro Bridge.** D-10.
- **No new captcha provider.** Turnstile only; a second provider is a separate proposal.
- **No changes to the Astro Bridge commerce envelope** (`nvoos-commerce/v1`) — out of scope, owned by 092/106/110/112.
- **No relicensing of existing distributed copies.** Any change is prospective (145 precedent).
- **No published price list.** §8 sets the structure and OQ-10 records a launch bracket ($99 /
  $249 / $599), but neither is a public commitment — the numbers are checked against live
  competitor pricing in Phase 3 before anything is published.

---

## 12. Success metrics

| Metric | Baseline | Target |
|---|---|---|
| Security-ladder divergences (fixture mismatches between products) | 6 known (F-1…F-6) | 0, enforced by CI |
| Duplicated ladder lines | ~315 × 2 | < 60 each (adapter + config) |
| Time to add a new guard | two implementations, two test suites | one implementation, one fixture row, two verifications |
| Forge Bridge wp.org compliance | passes 18-point review | still passes after any packaging change |
| Astro Bridge rate-limit enforceability | spoofable key | trusted-proxy gate; peer-trust fixture green |
| Free→paid conversion (Astro) | n/a | observe against the 1–3% baseline for two quarters; do not forecast |

---

## 13. Decision status

All ten questions raised in the draft were **accepted on 2026-11-29**. None is
outstanding. Grouped by what the decision settles:

| Group | Questions | Settled outcome |
|---|---|---|
| **Compliance and packaging** | OQ-2, OQ-6, OQ-8, OQ-9, OQ-10 | Capacity-licensed, trial-only, off-site product; no free tier; docs-only support for free Forge users; Freemius or Lemon Squeezy (EDD excluded); $99 / $249 / $599 launch bracket. |
| **Commercial scope** | OQ-1 | No `nvoos-forge-pro` in this scope. The forge audience is a referral channel. |
| **Contribution and placement** | OQ-3, OQ-4 | DCO (no CLA); monorepo `lib/forms-core/`. |
| **Behavioural** | OQ-5, OQ-7 | No second inbox; the `funiq/v1` alias stays until 2.0. |

Two items remain *execution* choices rather than open questions, both taken in
Phase 3: the final vendor pick between Freemius and Lemon Squeezy (OQ-9), and the
launch price check against live competitor pricing (OQ-10).

Nothing here gates Phase 0 or Phase 1: the six gate-ladder fixes (F-1…F-6) are
correct under every decision.

---

## 14. References

Full citations, quotations, and retrieval dates are in
[`171-bridge-product-architecture-research.md`](./171-bridge-product-architecture-research.md).

- WordPress.org Detailed Plugin Guidelines — https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
- GNU license list / GPL FAQ — https://www.gnu.org/licenses/license-list.html · https://www.gnu.org/licenses/gpl-faq.html
- OWASP CSRF Prevention Cheat Sheet — https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html
- OWASP ASVS 5.0.0 — https://owasp.org/www-project-application-security-verification-standard/
- Cloudflare Turnstile server-side validation — https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
- IETF `Idempotency-Key` draft-09 — https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/
- IETF `RateLimit` draft-12 — https://datatracker.ietf.org/doc/draft-ietf-httpapi-ratelimit-headers/
- GitHub webhook validation — https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries
