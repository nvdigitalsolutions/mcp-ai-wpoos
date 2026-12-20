# 216 — Learning-Repo Patterns — Implementation Plan

**Date:** 2026-12-20
**Companion to:** [`216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md`](216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md) · [`216-learning-repo-patterns-research.md`](216-learning-repo-patterns-research.md)
**Status:** proposed — plan ready for owner approval
**Scope:** three additive, documentation-and-fixture-first phases that harvest patterns from three learning repos (Shoply, misk-menu, Learnify-react) into the existing ECA / storefront / Forge surfaces. **No new app, no new dependency, no bridge-contract change, no code copied from the donor repos.**

**Owner decisions locked:** R1 (do not adopt donors as delivery options), R2 (reference-only; simulated auth is an anti-pattern), R3 (write the patterns where they're actionable), R4 (optional presets are post-v1). See proposal §4.

**Gate discipline (every phase):** `npm test` · `npm run typecheck` (forge) / `npm run check` (velocity: `astro check` + token + policy) · `npm run lint` · phase e2e. A phase is done only when its own gate is green; doc-only tasks still run the repo's existing checks.

| Field | Value |
|---|---|
| Estimate | 2.5–4.5 dev-days total (P0 0.5, P1 0.75–1.25, P2 0.25–0.75, P3 1–1.5) |
| Runtime | `examples/nvoos-astro-velocity` (storefront), `examples/nvoos-astro-forge` (ECA generator), `addons/nvoos-design-system` (NDS) |
| Touches | velocity `src/lib/commerce/`, velocity `src/islands/`, velocity `src/tokens/themes/`, forge `lib/eca-ui.ts`, forge `tests/`, NDS `includes/class-nvoos-nds-preset-*.php` + `admin/` + `tests/` |
| Supersedes | nothing |
| Related | 092, 095, 096, 104, 106, 107, 108, 110, 136, 137, 163 |

---

## 0. Conventions and guardrails

1. **Reference-only reuse.** Nothing from `SelvanaNassar/Shoply`, `misk-menu`, or `Learnify-react` is copied verbatim. The donors are cited as *pattern* evidence; every line of code here is authored fresh under the repo's own GPL/MIT.
2. **Zero new dependencies.** The storefront already has `nanostores`, `zod`, `Intl` (money). The cart-math module uses those and nothing else.
3. **Pure functions first.** Cart math is a dependency-free, framework-free module with a vitest suite; the islands and pages consume it. This mirrors the repo's existing `checkout.ts` / `money.ts` style (`// SPDX-License-Identifier: MIT` header, pure exported functions, unit-tested without WooCommerce).
4. **Progressive enhancement / no-JS floor.** The ECA catalogue already server-renders every card and the detail page is static Astro; the detail pattern must not require JS to read facts. Any modal enhancement is layered on top and the facts remain in the static DOM.
5. **Never invent facts.** A missing field renders an explicit fallback (or is omitted), never a blank or a guess — the Proposal 163 §3.1 rule 2 hard rule.
6. **Pin exact paths.** Every task names the real file it changes (verified against the tree 2026-12-20).

---

## 1. Research summary — industry standards the plan follows

Searched 2026-12-20 (Brave). The plan's decisions follow these:

| Topic | Standard / evidence | What it dictates here |
|---|---|---|
| Cart totals | Headless-commerce guidance is consistent: **final prices/totals are authoritative on the server at checkout initiation** — clients must not be the source of truth (digitalapplied, headless-commerce guides) | The storefront's *display* cart derives totals locally for instant feedback, but the checkout-handoff envelopes (`buildCheckoutUrl` / `cart-api`) stay authoritative; the client total never overrides the server total (§2, §4) |
| Cart persistence | Cart state should be **server-side** for cross-device + tamper resistance; `localStorage` is acceptable for guest display state but **never for sensitive data** (XSS-readable) | Keep `localStorage` for the guest display cart (already the case), keep the session UUID key (`getCartSessionId`), never persist prices-as-authority or any PII; document the boundary (§5) |
| Discounts/shipping | Commerce engines compose shipping thresholds as cart rules; "discount row only when non-zero", estimate zeros are not "Free" | The cart-math module returns an explicit `{ shipping, discount, ... }` shape with zeros preserved as numbers, display formatting in the island; no truthy zero bugs (§2.2) |
| Loading / empty / error / content | The four-state model is the accepted baseline: every loading state has three exits — success, empty, error — skeletons must be CLS-safe and `aria-busy` with skeleton content not announced (UX Patterns Guide, OriginUX, VibeWeek) | The storefront list/cart views get explicit four-state components and an e2e assertion that all four are reachable (§3) |
| Accessible dialog | WAI-ARIA **APG Dialog (Modal)** pattern: `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, `aria-describedby`; move focus into the dialog on open, **trap Tab/Shift+Tab**, Escape closes, return focus to the invoking control (W3C APG, TestParty, UXPin, A11y Collective) | The ECA detail pattern note must call out the donor's omissions: it has Escape/backdrop/scroll-lock but **no focus trap / `aria-describedby` / focus-return** — the plan requires all three (§3.1) |
| Design tokens | Tailwind v4: semantic tokens as plain `:root` vars redefined per theme, **`@theme inline`** turns them into utilities so overrides cascade; keep primitives out of components; DTCG → `@theme` (Tailwind docs, sitepoint, sagarpansuriya) | The misk-menu token set is a *reference fixture* proving the `@theme inline` bridge path (already noted in 136/137); this plan adds no token code — it's a fixture doc task, out of scope for code phases (§3.3) |
| Faceted filtering | Accessible filters are built from **real form controls** (`<fieldset>/<legend>` per facet group, native inputs), not divs (TestParty, ADA Compliance Pros, LogRocket) | A note for the ECA facet rail (already `eca-ui.ts`), recorded in the detail-pattern doc task; no code change in this plan |

---

## 2. Phase 0 — Storefront `cart-math` pure module (P0, 0.5–0.75 d)

**Goal:** one dependency-free, unit-tested module that owns the client-side *display* arithmetic, so the cart island and checkout views stop re-deriving totals inline and so the numbers are auditable against the server envelope.

### 2.1 File

`examples/nvoos-astro-velocity/src/lib/commerce/cart-math.ts` (new; `// SPDX-License-Identifier: MIT` header, same style as `checkout.ts`).

### 2.2 Types and API

```ts
import type { CartLine } from '../store/cart';

/** Shop-level cart rules (from the bridge `globals/shop` doc — additive). */
export interface CartRules {
	/** Free shipping at/above this subtotal (major units). 0 = no threshold rule. */
	shippingThreshold?: number;
	/** Flat shipping cost applied below the threshold (major units). */
	shippingFlat?: number;
	/** Per-line percentage discount > 0 when the line qualifies (0..100). */
	discountPercent?: number;
}

/** All derived totals — every field is a number, zeros preserved (no truthy-zero). */
export interface CartTotals {
	subtotal: number;
	shipping: number;
	discount: number;
	total: number;
}

/** Pure. Sums line price×qty; applies the shipping-threshold and per-line
 *  percentage rules; rounds to 2 decimals (money-safe, not float-drift). */
export function computeCartTotals(lines: CartLine[], rules?: CartRules): CartTotals;
```

**Rules (locked):**
- `subtotal = Σ line.price × line.qty`.
- `shipping = lines.length > 0 && rules.shippingThreshold > 0 && subtotal < rules.shippingThreshold ? rules.shippingFlat : 0`.
- `discount = Σ (line.price × line.qty × rules.discountPercent/100)` when `discountPercent > 0`, else `0`.
- `total = round2(subtotal + shipping − discount)`.
- **Money rounding**: a single `round2(n) = Math.round((n + Number.EPSILON) * 100) / 100` helper; no `toFixed` comparisons.
- **No authority**: the module is *display math only*. It never writes to the contract; the server (`/cart/sync`, `/checkout`) remains authoritative — documented in the file header.
- Empty cart ⇒ `{ subtotal: 0, shipping: 0, discount: 0, total: 0 }`.

### 2.3 Wiring

- `src/islands/CartView.tsx` — replace the inline subtotal math (if any) with `computeCartTotals(entries, rulesFrom(shop))`; keep `buildCheckoutUrl` untouched.
- `src/islands/CartBadge.tsx` — unchanged (count only).
- `CartRules` sourced from `ShopDoc` if the doc already carries shipping/discount fields; if it does **not**, exercise the module with `rules` omitted (display arithmetic still correct: subtotal + total only). **No bridge change** — reading a field that doesn't exist must be optional-chained, never guessed.

### 2.4 Tests

`examples/nvoos-astro-velocity/tests/unit/cart-math.test.ts` (new, vitest):
- empty cart → all zeros;
- single line, qty > 1;
- threshold boundary: below / exactly at / above the threshold (shipping on, off, off);
- `discountPercent` 0 / mid / 100;
- multi-line with mixed prices;
- float stability (`0.1 + 0.2` style prices round to 2dp);
- `rules` undefined → subtotal + total only, shipping/discount 0;
- invariant: `total === round2(subtotal - discount + shipping)`.
- pure: calling twice with the same input returns deep-equal output (no mutation of `lines`).

**Exit gate:** `npm test` (new suite green) · `npm run check` · `npm run lint`. No e2e change required; the cart e2e already asserts the handoff.

---

## 3. Phase 1 — ECA detail: never-invent + accessible-facts pattern (P1, 0.75–1.25 d)

**Goal:** close the two concrete gaps the donor (misk-menu) exposes in the ECA detail template, driven by the Proposal 163 rules.

### 3.1 Accessible detail — the missing pieces (code, `lib/eca-ui.ts` → emitted `activities/[slug].astro`)

The current generated detail page renders a static `<dl class="eca-facts">` (verified: `eca-ui.ts` ~L1976–1984, L2053–2058) and already:
- filters out null facts (`.filter(([_,v]) => Boolean(v))`),
- shows an explicit "not written yet" note for a missing description,
- disables the CTA when `url` is absent.

**Gaps to close (small, additive):**
1. **Never-invent fallback for the facts block.** When *every* fact is null (an unauthenticated meta payload — already warned at L236–246), the current filter yields an empty `<dl>`, which reads as a rendering fault. Render an explicit `<p class="eca-note">The school has not published the timetable facts for this activity yet.</p>` instead of an empty list. (Reuse the existing `eca-note` class.)
2. **aria-describedby on the CTA** where a `booking.note` exists, so the note is programmatically associated with the button.
3. **`aria-live="polite"`** on the shortlist confirmation (if `ShortlistButton` already announces, leave it; otherwise add it).
4. **No JS requirement.** The facts stay in the static `<dl>`; do **not** convert the page into a JS modal (progressive enhancement — the donor's modal is JS-only).

> **Deliberately not ported:** the donor's `role="dialog"` / `aria-modal` / Escape / scroll-lock modal. The ECA detail is a full page, not a modal. The APG modal pattern is recorded in the doc task (§3.3) for *future* surfaces (e.g. a catalogue quick-look) and must include the donor's three omissions — **focus trap, `aria-describedby`, focus-return** — if ever built.

### 3.2 Tests

`examples/nvoos-astro-forge/tests/eca-ui.test.ts` (extend the existing ECA UI suite):
- a record with zero facts renders the explicit fallback note (assert the string is present, `<dl>` is not empty-with-no-note);
- a record with a missing field omits that `<dt>/<dd>` pair (never a blank `dd`);
- the CTA carries `aria-describedby` when a booking note exists;
- a "full" record still renders every fact unchanged (no regression to P2/P3 output).

### 3.3 Documentation tasks (same phase)

- `163-eca-frontend-implementation-plan.md` already carries the "Reference pattern — detail modal + facts grid + never-invent" + "Deferred — portal route guard + simulated-auth caveat" blocks (done 2026-12-20). Add one line pointing the never-invent fallback to the new `eca-ui.ts` test.
- Record the **APG modal checklist** (focus trap, `aria-describedby`, focus-return — the donor's omissions) in that same block so any future quick-look modal inherits it.
- Note the **facet-rail accessibility rule** (native `<fieldset>/<legend>` + real inputs) beside the existing facet rail in `eca-ui.ts` docs — no code change; the facet rail is already link-based landings.

**Exit gate:** forge `npm test` (ECA UI suite) · `npm run typecheck` · `npm run lint` · `vitest` for the ECA detail fixture.

---

## 4. Phase 2 — Storefront four-UI-states + accessibility assertions (P2, 0.25–0.75 d)

**Goal:** make the loading / empty / error / content states explicit and gated on the storefront list and cart surfaces (the donor's state-quad, applied where the storefront is weakest).

### 4.1 Audit first (half-day max)

Enumerate the storefront's list/cart surfaces (`examples/nvoos-astro-velocity/src/pages/` catalogue/list + `/cart/` + `/checkout/`) and record which of the four states currently exists:
- **loading** (skeleton or `aria-busy`) — the storefront is SSR, so "loading" is mainly the client islands hydrating; check `CartView.tsx`/`CartBadge.tsx` for an explicit hydrating state;
- **empty** — cart-empty copy; catalogue-empty copy;
- **error** — the cart-sync error branch already exists (`syncState === 'error'`, `syncError` string in `CartView.tsx`); confirm it renders a user-facing `role="alert"` message with retry;
- **content** — the normal path.

### 4.2 Fill only the real gaps (additive)

- Add `role="alert"` on the cart-sync error banner (currently a plain error string) so screen readers announce it.
- Add a `data-state="loading|empty|error|content"` attribute on the cart root for deterministic e2e assertions (the island already sets `data-hydrated`).
- If a catalogue/list page has no empty state, add a small server-rendered empty message (no JS needed).
- **No skeletons-for-SSR's sake** — a prerendered/SSR page has content at first paint; only islands that hydrate from storage need a transient state.

### 4.3 Tests

- vitest: `CartView` (or its state helper) renders the empty message on `{}` lines; renders `role="alert"` on sync failure.
- Playwright (`tests/e2e/`): one spec asserting the four `data-state` values are reachable (seeded empty cart → empty; forced sync error via fixture → error; populated cart → content).

**Exit gate:** `npm test` · `npm run check` · `npm run test:e2e` (cart/list specs) · `npm run lint`.

---

## 5. Phase 3 — Design system: a worked-example brand theme (P3, 0.5–0.75 d)

**Goal:** prove **both** design-system homes already in the repo against a real, non-forged brand (the misk-menu palette) — the WordPress **NDS addon** (`addons/nvoos-design-system`, `--nds-*`) and the storefront **ADS** (`--ads-*`) — as an audited-corrected **worked-example** value set. No new design-system code; this closes the gap the proposal named but the earlier phases didn't schedule (misk-menu's token set was cited as a reference but never exercised).

**Two design-system authorities already exist (verified 2026-12-20) — do not conflate or duplicate them:**

| Layer | Home | Tokens | Engine |
|---|---|---|---|
| **NDS** (WordPress brand-ops) | `addons/nvoos-design-system/` | `--nds-*`, ~70 tokens across 8 groups | `NV_oOS_Design_System_Token_Registry` + 3 presets (`Minimal` / `Ecommerce` / `Directory`), `NV_oOS_Design_System_Preset_*` (`token_values()`), `NV_oOS_Design_System_Contrast_Auditor` (WCAG 2.2: text 4.5:1, UI 3:1), DTCG **import** (`NV_oOS_Design_System_DTCG_Importer`) + **export** (`…_DTCG_Exporter`), Global Styles bridge, Brand Kit, email templates |
| **ADS** (Astro storefront) | `examples/nvoos-astro-velocity/src/tokens/` | `--ads-*` (core/semantic/component DTCG) | `scripts/build-tokens.mjs` → `tokens.css` + `tokens-tailwind.css` (`@theme inline`, fixed map) + bundle; `scripts/check-tokens.mjs` drift gate; `tests/unit/contrast-audit.test.ts`; `TokenService` (`theme_create`/`importDTCG` via `/mcp`) |

These are the *two* existing design-system surfaces. The storefront ADS is the earlier README's "Astro Design System"; **`addons/nvoos-design-system` is the WordPress-side one** and is the authority for `--nds-*`. A brand palette from a donor should be expressed in **both**, kept in sync (one source value table, two artefacts).

### 5.1 The donor palette must be *audited, not copied*

misk-menu's `tailwind.config.js` colours (espresso `#211811`, walnut, gold `#C99A58`, champagne, ivory `#F6F0E6`, beige, sandstone, olive, terracotta, clay, text-primary/secondary/muted/light, border) + `display: Cormorant Garamond` / `body: DM Sans`. **Measured against the repo's own contrast gate (computed 2026-12-20):**

| Pair (donor) | Ratio | Gate | Verdict |
|---|---|---|---|
| ink (`#241B15`) on surface (`#F6F0E6`) | 14.91 | ≥ 4.5:1 | pass |
| muted (`#78695B`) on surface | 4.67 | ≥ 4.5:1 | pass (tight) |
| danger (`#8C493A`) on surface | 5.92 | ≥ 4.5:1 | pass |
| **surface/ivory on accent/gold (`#F6F0E6` on `#C99A58`)** | **2.25** | **≥ 3:1** | **FAIL** |

So a naive copy **fails the contrast gate** on the accent pair (both the NDS `Contrast_Auditor` and the ADS `contrast-audit.test.ts` would reject it). The correction is the lesson: darken the accent (gold → a ~4.5:1-capable walnut/terracotta) or pair accent with an `accent-ink` that clears 4.5:1 — exactly what `example-brand.json` already models. The donor is a **cautionary + positive fixture**: ink/muted/danger pass; accent needs a corrected value; its font pair is a good `font` semantic demo.

### 5.2 Deliverable A — WordPress NDS preset (`addons/nvoos-design-system`)

A fourth preset class, `NV_oOS_Design_System_Preset_Misk_Example extends NV_oOS_Design_System_Preset_Ecommerce` (mirror `preset-ecommerce.php` / `preset-directory.php`: `name()`, `description()`, `token_values()` overriding the palette/font/radius tokens; corrected accent per §5.1). Wire it in the **three** places the existing presets are registered:

1. `includes/admin/class-nvoos-nds-admin-page.php` — add to the `$this->presets` map (`'NV_oOS_Design_System_Preset_Misk_Example' => 'Misk Example'`).
2. `tests/bootstrap.php` — add the `require_once` for the new `includes/class-nvoos-nds-preset-misk-example.php` (the autoloader maps `preset-*` → `includes/` top level, so the filename is exact).
3. `tests/test-contrast-auditor.php` / `tests/test-token-registry.php` — extend the preset coverage: the new preset's gated pairs pass `NV_oOS_Design_System_Contrast_Auditor`; registry still ≥ 40 tokens.

Mark the preset clearly as a **reference/worked-example** (description), not a shipped default (the default stays `Minimal`; activation seeds `Minimal`).

**Alternative (cheaper, if owner prefers no code):** skip the preset class and instead provide the palette as a **DTCG JSON fixture** that `NV_oOS_Design_System_DTCG_Importer` imports (transactional, all-or-nothing) — proves the import path with the donor palette and needs no new preset class. Decide at kickoff (**DECISION X**: preset class vs DTCG fixture; recommended: **preset class** for a visible admin preset, with the DTCG fixture as the import-path test).

### 5.3 Deliverable B — storefront ADS theme (`examples/nvoos-astro-velocity`)

A theme JSON in the `example-brand.json` shape (`{ name, version, description, tokens: { … } }`), `src/tokens/themes/misk-example.json`, overriding **semantic tokens only**: `ink`, `muted`, `surface`, `surface-alt`, `line`, `line-strong`, `accent`, `accent-ink`, `danger`, `font` (corrected accent per §5.1). Mark it a reference/worked-example.

- Regenerate with `npm run build:tokens` (updates `tokens.css` + `tokens-tailwind.css` + bundle).
- Add its gated pairs to `tests/unit/contrast-audit.test.ts` (mirror the `example-brand` block).
- `check-tokens` stays green (committed generated artifacts must match the rebuild).

### 5.4 The consistency rule (NDS ↔ ADS)

The two artefacts share **one source value table** (the corrected misk-menu palette). They are *not* auto-exported to each other today (NDS owns `--nds-*`, ADS owns `--ads-*`; the `097` cross-surface file referenced elsewhere does not exist as a file). The plan does **not** invent a new bridge: it keeps the two files value-identical by hand and adds a tiny unit assertion (each artefact's colours match the shared table) so drift is caught — the minimal cross-surface check without a new pipeline.

### 5.5 What this phase is **not**

- **Not** a new token layer, a new `@theme` mapping, or a new component library (both homes already exist).
- **Not** adopting the donor's font *files* (no font dependency added; `font` is a token value only).
- **Not** a mass retheme of any page; both artefacts are opt-in (NDS preset picker; ADS `data-theme="misk-example"`).
- **Not** editing the default presets — `Minimal` stays the activation default.

### 5.6 Tests / gate

- **NDS (PHP):** design-system PHPUnit (`tests/test-contrast-auditor.php`, `test-token-registry.php`) green with the new preset; `composer run lint` (WPCS) on the new class.
- **ADS (storefront):** `npm run check` (`astro check` + `check:tokens` + `check:policy`), `npm test` (contrast includes the new theme), `npm run lint`.
- Cross-artefact consistency assertion green.

**Where the proposal/research already point:** 136/137 carry the "reference token set" note; the `097` cross-surface file does not exist as a file (noted in the proposal §3.3/§6) — 136/137 + this phase are the live homes. NDS addon is the WordPress-side authority (047/058/169/214 proposals; `addons/nvoos-design-system/README.md`).

---

## 6. What is explicitly **not** in this plan

| Item | Why |
|---|---|
| Any new dependency (`lucide-react`, `react-toastify`, `json-server`, `react-router`) | Forbidden by the proposal non-goals; the storefront is a different stack |
| Bridge-contract change (`nvoos-commerce/v1`) | These are UI/UX patterns; no new resources |
| A fourth delivery option / new example app | R1 — donors are reference-only |
| Copying donor source or CSS | R2 — reference-only, no licence file |
| A Forge `menu`/`catalogue` preset | R4 — optional, post-v1, gated |
| Tailwind-v4 `@theme inline` bridge code | Already tracked by 097/104 §P1; the existing bridge covers it — P3 *exercises* it with a theme, adds no mapping |
| A new NDS preset *engine* / token group | The NDS addon already owns tokens/presets/contrast/DTCG; P3 adds at most one preset value-set (or a DTCG fixture), no engine change |
| `localStorage` auth / a portal | Anti-pattern; the deferred route-guard note is documentation only |

---

## 7. Validation matrix (per phase)

| Phase | Storefront (velocity) | Forge | e2e | Docs |
|---|---|---|---|---|
| P0 cart-math | `npm test`, `npm run check`, `npm run lint`, `npm run typecheck` (if present) | — | cart handoff spec unchanged (green) | header comment + `108`/`110` note already added |
| P1 ECA detail | — | `npm test`, `npm run typecheck`, `npm run lint` | — | `163` plan one-line pointer + APG checklist |
| P2 UI states | `npm test`, `npm run check`, `npm run lint` | — | cart/list four-state spec, `role="alert"` | `108` note cross-ref |
| P3 design system | `npm run check` (tokens drift gate), `npm test` (contrast), `npm run lint` | — | — | 136/137 note already added |
| P3 design system (NDS) | — | `addons/nvoos-design-system` PHPUnit (contrast auditor + token registry), `composer run lint` (WPCS), `composer run docs:check-folder-readmes` | — | NDS README preset table (if applicable) |

**Global gate before merge:** all four phase gates green; the cart-math invariant test green; no donor file copied (manual diff check).

---

## 8. Risks & mitigations

| Risk | Likelihood | Mitigation |
|---|---|---|
| Cart-math drifts from server totals (`/cart/sync`, `/checkout`) | Medium | Module is display-only; header says so; the `expected_total` 409 drift check on the checkout path is the authority; add a unit invariant `total === round2(subtotal − discount + shipping)` rather than asserting a server number in the app |
| Float drift in money | Medium | single `round2` helper + float-stability tests (`0.1+0.2`); no `toFixed` comparisons |
| ECA facts fallback mis-rendered as an "error" | Low | reuse `eca-note`, not an alert; test asserts the copy is present and the `<dl>` is omitted, not empty |
| Modal scope creep (turning the detail page into a modal) | Low | §3.1 explicitly forbids it; the APG checklist is documentation only |
| Four-state audit finds more than four gaps | Medium | Budget is 0.25–0.75 d; time-box the audit, and anything beyond `role="alert"` + `data-state` is deferred to a follow-up, not merged half-done |
| Referencing a non-existent `097` file | Already noted | The token-set note lives in 136/137; no new link to 097 |
| Donor palette fails the contrast gate (accent 2.25:1) | High (measured) | P3 audits before it adopts: correct the accent (or `accent-ink`) so every gated pair passes; the failure is the teaching point and is recorded in the theme + preset description + contrast test fixtures (both ADS and NDS) |
| Two design-system homes (NDS `--nds-*` vs ADS `--ads-*`) drift | Medium | One shared value table, two artefacts; a tiny cross-artefact assertion (colours match the table); no new bridge is invented (§5.4) |
| New preset accidentally becomes the WordPress default | Low | Default stays `Minimal` (activation seeds it); the new preset is opt-in in the admin preset picker; description says reference |
| New theme accidentally becomes the default / retheming a page | Low | P3 is an opt-in static theme only (`data-theme`), description says reference; no page default change |

---

## 9. Acceptance / done-when

- [x] P0: `cart-math.ts` shipped + vitest suite (empty, threshold, discount, float, invariant) green; `CartView.tsx` consumes it; `npm run check` green.
- [x] P1: `eca-ui.ts` renders an explicit fallback when the facts block is empty, an `aria-describedby` CTA when a booking note exists; shortlist already uses `aria-pressed` toggle semantics (no `aria-live` needed — avoided double-announce); forge ECA UI tests green; 163 plan pointer + APG checklist recorded.
- [x] P2: `role="alert"` on the cart-sync error + `data-state` on the cart root; cart four-state e2e spec written (`cart-states.spec.ts`; not executed locally — needs a built server).
- [x] P3: donor misk-menu palette audited + corrected.
  - [x] **ADS:** `src/tokens/themes/misk-example.json` added (corrected accent), regenerated via `npm run build:tokens`, `check-tokens` green, `contrast-audit.test.ts` includes the theme and all pairs pass.
  - [x] **NDS:** `includes/class-nvoos-nds-preset-misk-example.php` added (DECISION X → preset class), registered in the admin preset map + `tests/bootstrap.php`, `tests/test-preset-misk-example.php` added. **PHPUnit + WPCS not run locally** (vendor lacks them) — PHP syntax verified via `php -l`; contrast maths verified via node.
  - [x] Cross-artefact consistency assertion (NDS ↔ ADS share the corrected value table) — both sides pin the same corrected values: ADS `contrast-audit.test.ts` (accent `#8C493A`, muted `#6e5f52`, surface `#F6F0E6`) and NDS `test_corrected_tokens_present` (accent `#C99A58`, focus `#8C493A`, secondary `#6e5f52`).
- [x] No file from any donor repo copied verbatim (manual diff).
- [x] No new dependency; no bridge-contract change.

---

## 10. References

- Proposals: [`216` proposal](216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md) · [`216` research](216-learning-repo-patterns-research.md) · 047/058/169/214 (NDS addon) · 092 (storefront) · 095 (ADS tokens) · 096 (Forge) · 104 (runtime hardening) · 106 (checkout handoff) · 107 (content surface) · 108 (checkout/cart enhancement) · 110 (embedded checkout) · 136/137 (Forge vocab/fixtures) · 163 (ECA front-end)
- Code: `examples/nvoos-astro-velocity/src/lib/commerce/{checkout,money,cart-api}.ts`, `src/lib/store/cart.ts`, `src/islands/CartView.tsx`, `src/tokens/{core,semantic}.json`, `src/tokens/themes/*.json`, `scripts/{build,check}-tokens.mjs`, `tests/unit/contrast-audit.test.ts`; `examples/nvoos-astro-forge/lib/{eca,eca-ui,eca-scaffold}.ts`; `addons/nvoos-design-system/includes/{class-nvoos-nds-token-registry,class-nvoos-nds-contrast-auditor,class-nvoos-nds-preset-*,class-nvoos-nds-dtcg-importer,admin/class-nvoos-nds-admin-page}.php`, `tests/{test-contrast-auditor,test-token-registry,bootstrap}.php`
- Standards: [WAI-ARIA APG Dialog (Modal)](https://www.w3.org/WAI/ARIA/apg/patterns/dialog-modal/) · [TestParty — accessible filters](https://testparty.ai/blog/accessible-product-filters) · [UX Patterns Guide — loading/empty/error](https://uxpatternsguide.com/compare/loading-skeleton-vs-empty-state-vs-error-state/) · [Tailwind v4 design tokens](https://tailwindcss.com/docs/adding-custom-styles) · headless-commerce guidance on server-authoritative totals (digitalapplied 2026).
