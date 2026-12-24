# Proposal 216 — Patterns from Three Learning Repos: ECA, Shopify & Astro Forge/Bridge

**Status:** proposal — research complete, decision requested (**DECISION** markers below)
**Date:** 2026-12-20
**Research:** [`216-learning-repo-patterns-research.md`](216-learning-repo-patterns-research.md)
**Plan:** [`216-learning-repo-patterns-implementation-plan.md`](216-learning-repo-patterns-implementation-plan.md)
**Relates to:** 092 / 095 / 096 / 098 / 104 / 105 / 106 / 107 / 110 / 112 / 163 / 171 (Astro Forge + storefront + bridge + ECA front-end + Shopify sync)

**Source repos (evaluated as *pattern donors*, not dependencies):**
- `github.com/SelvanaNassar/Shoply` — React 19 + Vite + Tailwind e-commerce SPA (DummyJSON API, JSON Server mock orders, localStorage cart/favourites)
- `github.com/SelvanaNassar/misk-menu` — React + Vite + Tailwind QR digital restaurant menu (editorial-luxury design system, structured dish data, availability + allergens + prep time)
- `github.com/SelvanaNassar/Learnify-react` — React (CRA) + React Router 7 educational platform (simulated localStorage auth, `PrivateRoute` layout guard, course catalogue with search/filter/detail)

All three are personal learning projects (no licence file present → **reference only, no code copied**). They were read at source level (`src/` components, hooks, data modules, `tailwind.config.js`, `package.json`) to extract *transferable patterns* — the same method as Proposal 104's Astro-ecosystem analysis.

> **Learnify-react verdict:** weakest of the three as a donor (no design-token system, no cart/data hooks beyond what Shoply already covers). It contributes exactly one pattern worth recording — the **layout-route guard** composition — plus a caveat to state loudly: a `localStorage` `user` flag is a **UI gate only, never an auth boundary**.

---

## 1. Executive answer to the question that prompted this

> *"Would it make sense to use these repos as options in addition to Astro CMS / WP|Laravel / Astro Frontend?"*

**Short answer: No — they should not become a fourth delivery option. They are pattern donors.**

The delivery stack is already settled and healthy:

| Option | Role | Proposal |
|---|---|---|
| **WordPress / Laravel + NV oOS** | Host + system of record (data, tools, MCP) | 090, 163, 171 |
| **Astro Forge** | WP/Woo → static/SSR Astro frontend generator | 096, 114–143, 199 |
| **Astro Storefront (`nvoos-astro-velocity`)** | Managed tier: SSR storefront + `/mcp` + bridge contract (`nvoos-commerce/v1`) | 092, 104, 107, 110 |
| **Bridge (`nvoos-astro-bridge`)** | Contract owner: the Payload-shaped envelope the frontend binds to | 105, 106, 112, 148, 171 |

Shoply and misk-menu are *front-end prototypes against mock/static data*. They solve nothing the Forge/Storefront/Bridge track doesn't already solve, and they have no backend contract, no auth, no CMS, no SEO surface, no SSR/cache discipline, no tests. Adding them as options would create a fourth, unsupported delivery path — exactly the architectural drift Proposals 171 (bridge product architecture) and 174 (polyglot boundary) exist to avoid.

**What is genuinely valuable** is a set of concrete, reusable UX/data patterns inside them that map cleanly onto three existing surfaces:

1. **ECA toolkit + its Astro front-end (Proposal 163)** — misk-menu is a near-perfect miniature of a "structured catalogue + detail modal + facets" UI; its dish record (availability, prep time, tags, allergens, categoryId) maps onto the ECA record (`schedule`, `capacity`, `pricing`, `status`, `categories`).
2. **Shopify / shipfy toolkit + commerce storefront (Proposals 106, 112, 148, 110)** — Shoply's cart/favourites/discount/pagination/sort hooks and its loading/empty/error state triad are exactly the client-side primitives the commerce surfaces need (and the gaps Proposals 106/108 named).
3. **Astro Forge / Bridge templates (096, 104, 114–143)** — both repos ship a small, clean, *typed* design-token block (`tailwind.config.js` espresso/ivory/gold, display/body fonts) and a data-driven section vocabulary that reinforces the Forge preset/band model (136/137) and the ADS→Tailwind v4 token bridge (097/104).

So the recommendation is: **harvest patterns, not projects.** Publish them as (a) this proposal + research note, (b) concrete additions to existing skill/spec docs, and (c) optional presets/components in the Forge + storefront, gated behind the existing tests.

---

## 2. What each repo actually is (grounded)

### 2.1 Shoply — commerce SPA reference
- **Stack:** React 19.2, React Router 7, Vite 8, Tailwind 3.4, lucide-react, react-toastify, json-server (mock orders), localStorage.
- **Data:** DummyJSON products/categories (REST); JSON Server for simulated order submission (`db.json`).
- **Patterns worth stealing:**
  - **State:** `CartContext` — pure reducer-style add/minus/delete/clear with quantity merge, derived `subtotal`, `shipping` threshold, `discount` (products ≥12% off), `total`; persisted to `localStorage` with a guarded `JSON.parse` (try/catch → empty cart). *This is a clean, testable cart-math shape.*
  - **Data hooks:** `useProducts` (loading/error/retry triad), `useCategories`, `usePagination` (slice-based), `useSort` (price/rating/discount). Small, single-purpose hooks — the right granularity.
  - **UI states:** explicit `ProductCardSkeleton`, `CategoryCardSkeleton`, `ProductDetailsSkeleton`, plus `EmptyState` and `ErrorState` components — the full "loading / empty / error / content" quad, which is an accessibility + perceived-performance standard.
  - **Discovery:** category navigation, search+sort, deals/discount filter, paginated list, product detail, favourites.

### 2.2 misk-menu — structured-catalogue + editorial reference
- **Stack:** React + Vite + Tailwind; static data modules (`dishes.js`, `categories.js`, `restaurant.js`); no backend.
- **Design system:** named colour tokens (espresso `#211811`, walnut, gold `#C99A58`, champagne, ivory `#F6F0E6`, beige, sandstone, olive, terracotta, clay, text-* ) + `display: Cormorant Garamond` / `body: DM Sans`; `maxWidth.container`, radius/transition tokens. **This is a ready-made DTCG/ADS-style token set** — the same shape the Forge design-import (098) and ADS (095) consume.
- **Data model:** dish record = `id, categoryId, name, description, price, image, tags[], allergens[], prepTime, isFeatured, isPopular, isAvailable`. Category record = `id, name, description`.
- **Patterns worth stealing:**
  - **DishDetail modal** — accessible dialog (`role="dialog"`, `aria-modal`, `aria-labelledby`), Escape-to-close, body-scroll lock, click-backdrop-to-close, quantity stepper clamped at 1, disabled add-to-order when `!isAvailable`, price = `price * quantity`, **allergen block with an explicit "No allergen information listed." fallback**, prep-time + availability as labelled facts.
  - **Facet navigation:** category filter + dynamic grid + featured/popular flags.
  - **Editorial art direction:** hero + labelled section eyebrow ("A taste to remember"), hairline dividers — the same band/section vocabulary the Forge emits (136).

### 2.3 Why they are *not* a delivery option
- Frontend-only, mock data, no contract versioning, no auth, no SEO/JSON-LD/sitemap, no SSR/caching, no tests/CI, no a11y gate beyond what's visible.
- Choosing between them and the existing stack would fragment the support surface (four frontends to keep alive) and violate the "one contract, many renderers" principle (092 §2.3, 171).
- Their actual strength is *pattern clarity at small scale* — precisely what a template/preset should encode, not what a separate delivery track should ship.

---

## 3. Where each pattern lands (the mapping)

### 3.1 → ECA toolkit + ECA Astro front-end (Proposal 163)

The misk-menu dish record and the `nvoos-eca/v1` record (163 §3.2) are structurally isomorphic:

| misk-menu field | ECA record field | Note |
|---|---|---|
| `categoryId` | `categories[].slug` | facet |
| `name` / `description` | `title` / `summary` / `descriptionHtml` | content |
| `isAvailable` | `status` (`active`) + `capacity.state` | **never invent** capacity/time (163 §3.1 rule 2) |
| `prepTime` | `schedule.durationMinutes` | derived from start/end |
| `tags[]` | `stages[]` / `yearGroups[]` | facet + card chips |
| `allergens[]` | (n/a — but the **explicit-empty fallback** rule applies to every optional ECA field) | *no invented facts* |
| `isFeatured` / `isPopular` | (curation) → optional `featured` flag | additive, optional-first |
| `price` | `pricing.amount` + `currency` + `period` + `display` | money as structured + display string |
| quantity stepper | enrolment/booking (stays in toolkit, not the site) | non-goal for v1 frontend (163 §1) |

**Deliverable:** the ECA front-end's **activity detail modal / stage page** should reuse the misk-menu *detail pattern* verbatim in spirit: accessible dialog, Escape + backdrop close, scroll lock, a labelled facts grid (When / Where / How long / Cost / Spaces), a chips row for `yearGroups`+`stages`, an explicit "Not provided" fallback for every absent field (never a blank or a guess), and a disabled CTA when `capacity.state` is full/waitlisted. This is a direct reuse of the 163 band/section vocabulary and the "provenance-explicit, no invented facts" rule.

**Where to write it:** add a "Detail-modal and facts-grid pattern" section to `163-eca-frontend-implementation-plan.md` and `163-eca-band-map.md`, citing misk-menu as the reference. No new code path — it's an implementation note for the existing `[activity]` template.

### 3.2 → Shopify / commerce toolkit + storefront (Proposals 106, 108, 110)

Shoply's cart/discovery primitives fill named gaps:

| Shoply pattern | Gap / proposal it maps to |
|---|---|
| `CartContext` cart math (subtotal/shipping-threshold/discount/total) | 106 §4.2 checkout handoff; 108 cart-enhancement gaps; 110 embedded checkout |
| `useProducts` loading/error/retry | storefront data-fetching pattern; FHIR of "no silent failure" |
| `usePagination` + `useSort` | catalogue list views on the SSR storefront (104) |
| `Skeleton`/`EmptyState`/`ErrorState` quad | storefront UX completeness (107 content-surface; 104 hardening) |
| `localStorage` guarded persistence | cart/favourites persistence rule ("never trust stored JSON") |
| favourites | optional wishlist — additive feature note, not v1 scope |

**Deliverable:** record the cart-math shape (pure derived totals, threshold shipping, percentage discount) and the state quad as *reference implementation notes* for the commerce storefront enhancements (108/110) and the Shopify-sync toolkit's buyer-facing surfaces (106, 112). The cart math is the one thing worth porting as a pure, unit-tested module in the storefront's `src/lib/commerce/` (it has no dependencies and maps 1:1 to the checkout-handoff doc). Everything else is a UX-checklist note.

### 3.4 → Auth-gated routes: the layout-route guard (deferred, 163 post-accounts)

`Learnify-react` is the weakest donor, but it carries one pattern worth recording for the **future** ECA parent/student portal (explicitly a v1 **non-goal**, 163 §1):

- **Layout-route guard composition** — a `<PrivateRoute>` layout route that renders `<Navigate to="/" />` when unauthenticated and `<Outlet />` otherwise, composed in `App.js` as `PrivateRoute → Layout → protected routes`. This is the standard React Router idiom for gating a whole route subtree (the later ECA portal, if/when accounts land).
- **Hard caveat — simulated auth is not auth.** Learnify's `AuthContext` persists a `user` object to `localStorage` and the `PrivateRoute` checks only that local flag. That is a **UI gate only**: it is trivially bypassed and must never be treated as an access-control boundary. The real gate stays server-side (WordPress capability / the read-only profile gate / Laravel middleware). Any future portal must authenticate and authorize on the server and treat the client route guard as cosmetics.

**Deliverable:** a short "deferred — portal route-guard reference" note in `163-eca-frontend-implementation-plan.md` (see §3.1's where-to-write-it) recording the pattern **and** the simulated-auth caveat. No v1 code.

### 3.5 → Astro Forge / Bridge (Proposals 096, 104, 114–143, 136/137)

- **Design tokens → ADS/Tailwind bridge.** misk-menu's `tailwind.config.js` colour+font+radius set is a clean example of the **core → semantic** token shape the ADS exports (095/097). It reinforces the still-missing **Tailwind v4 `@theme inline` bridge** (Proposal 104 §P1 / 097): Forge templates should be able to consume an ADS token set the way misk-menu consumes a hand-written one. **Two design-system authorities already exist** — the WordPress **NDS addon** (`addons/nvoos-design-system`, `--nds-*` + presets + DTCG import/export + contrast auditor) and the storefront **ADS** (`--ads-*`) — so the donor palette is expressed in both (plan §5), not treated as a new system.
- **Section/band vocabulary.** Both repos show the same section primitives the Forge's band/model already names (hero, feature-grid, card grid, detail). Use them as *reference fixtures* for the `136-forge-section-vocabulary` and `137-forge-vendor-agnostic-bands` presets — a tiny, real, non-Elementor "truth" set.
- **Explicit empty/footnote pattern.** misk-menu's "No allergen information listed." is the customer-facing analog of the Forge/ECA "no invented facts" rule (163) — worth calling out in the Forge template guidance as a content rule for optional facts.

---

## 4. Recommendations (with decisions)

**R1 (DECISION) — Do not add Shoply / misk-menu / Learnify as delivery options.** Keep the three-option stack (Astro CMS / WP|Laravel / Astro Frontend). Adopt them as *pattern donors* only. *(Recommended: yes.)*

**R2 (DECISION) — Reference-only reuse, zero code copy.** All three repos have **no licence file**; treat all code as reference-only until a licence is confirmed (or clone the patterns independently under the repo's own GPL/MIT). Do not paste files into `examples/`. **Exception to record explicitly:** `localStorage`-based simulated auth (Learnify's `AuthContext` + `PrivateRoute`) is **not** an approved pattern and must never be used as an access-control boundary — it is a UI gate only. *(Recommended: reference-only.)*

**R3 — Write the patterns down where they are actionable:**
- Add a "detail-modal + facts-grid + never-invent" note to `163-eca-frontend-implementation-plan.md` / `163-eca-band-map.md`.
- Add a deferred "portal route-guard + simulated-auth caveat" note to `163-eca-frontend-implementation-plan.md`.
- Add a "cart math + state quad" reference note to `108`/`110` (and a pure, unit-tested cart-math module to the storefront `src/lib/commerce/`).
- Add a "reference token set + section primitives" note to `136`/`137` and the Tailwind-v4 token-bridge work (097/104).

**R4 — Optional, additive, gated presets (out of v1):** a Forge `menu`/`catalogue` preset (from misk-menu's data shape) and a storefront wishlist/cart-math module (from Shoply), each behind the existing Forge/Storefront test + parity gates and owner approval. Not scheduled until 163 + 106/110 land.

---

## 5. Explicit non-goals

- No new example app, no vendored React source, no fourth frontend option.
- No change to the bridge contract (`nvoos-commerce/v1`) — these are UI/UX patterns, not new resources.
- No dependency additions (lucide, react-toastify, json-server, react-router are not adopted into Astro apps).
- No ECA booking/cart writes — those remain toolkit/system-of-record concerns (163 §1 non-goals).

---

## 6. Risks & caveats

- **Pattern-vs-product confusion.** The recommendation must be echoed in `docs/project/proposals/README.md` so a future agent doesn't treat these repos as installable.
- **Licence ambiguity.** No licence file on any of the three repos → reference only; confirm before any reuse.
- **Simulated-auth trap (Learnify).** A `localStorage` `user` flag + client `PrivateRoute` is a UI gate, not access control. Any future auth-gated surface must authorize server-side; do not cargo-cult the pattern.
- **Design drift.** misk-menu's tokens are brand-specific (espresso/gold); they must become *reference tokens*, not ADS defaults. Use them to prove the pipeline, not to set the palette.
- **Staleness.** All three are learning projects that may change repo layout; the stable artifact is this written mapping, not the URLs.

---

## 7. Acceptance / done-when

- [ ] Decision recorded on R1/R2 (do-not-adopt; reference-only). *(Recommendations R1/R2 were followed by the implementation plan §0; formal owner sign-off still to record.)*
- [x] 163 implementation plan gains the detail-modal/facts-grid/never-invent note + the deferred portal route-guard/simulated-auth caveat note.
- [x] 108/110 gain the cart-math + state-quad reference note (108: CartContext math + guarded persistence + four UI states; 110: consistent derived totals vs the draft-order doc). **Shipped:** pure `src/lib/commerce/cart-math.ts` + `tests/unit/cart-math.test.ts`; `CartView.tsx` consumes it.
- [x] 136/137 gain the token-set + section-primitive reference note (137 §8 vendor-agnostic fixtures; 136 reference fixtures). **097 gap noted:** the cross-surface NDS token file referenced in several proposals does not exist as a file; 136/137 carry the note.
- [x] P3 (implementation plan §5): the misk-menu palette audited against the contrast gate and **corrected** (donor accent 2.25:1, below 3:1), expressed in **both** design-system homes — `misk-example` theme in the storefront ADS (`src/tokens/themes/misk-example.json`) and `NV_oOS_Design_System_Preset_Misk_Example` in `addons/nvoos-design-system` — kept consistent via one value table.
- [x] `PROPOSALS` README cross-links 216 so the "these are donors, not options" stance is discoverable.
- [x] No file from any of the three repos is copied verbatim.
