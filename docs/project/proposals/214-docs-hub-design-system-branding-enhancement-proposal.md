# Proposal 214 — Docs Hub Design System Integration & Branding Enhancement

**Date:** December 19, 2026
**Status:** ✅ IMPLEMENTED (0.17.0 — Phases 0–4 delivered in one pass; see §15 Implementation status)
**Proposal number:** 214
**Scope:** `addons/docs-hub/` (standalone WordPress.org plugin `nvoos-docs-hub`, 0.16.0) and its integration with `addons/nvoos-design-system/` (1.0.1, the NV oOS Design System brand-ops plugin) and the site's WordPress theme/brand assets.
**Predecessors:** [047 — NV oOS Design System](./047-nvoos-design-system-addon-proposal.md) · [048 — Design System deferred email](./048-nvoos-design-system-deferred-email-enhancements.md) · [058 — DTCG token import](./058-nvoos-design-system-dtcg-token-import-proposal.md) · [169 — Design System Brand Ops + wp.org 1.0.0](./169-nvoos-design-system-wporg-brand-ops-proposal.md) · [087 — Docs Hub native island](./087-docs-hub-native-island-proposal.md) · [212 — Docs Hub knowledge-base parity](./212-docs-hub-knowledge-base-parity-gap-analysis.md) (G23 token bridge, §6.10 UI shell) · [`docs-hub-broken-link-repair-proposal.md`](./docs-hub-broken-link-repair-proposal.md)
**Related skill:** `mcp-ai-wpoos-spa-ui` (SPA build/test conventions, NDS tokens, Tailwind v4), `nvoos-design-system` addon docs (`docs/project/proposals/169-*`)
**Estimated effort:** 8–13 dev-days (Phases 0–4), one engineer + design review for brand assets.

---

## Table of contents

1. [Executive summary](#1-executive-summary)
2. [Problem statement](#2-problem-statement)
3. [Industry standards and best practices (2025–2026)](#3-industry-standards-and-best-practices-20252026)
4. [Current state — grounded in code](#4-current-state--grounded-in-code)
5. [Gap analysis](#5-gap-analysis)
6. [Proposed architecture](#6-proposed-architecture)
7. [Workstreams and deliverables](#7-workstreams-and-deliverables)
8. [Phased roadmap](#8-phased-roadmap)
9. [Decisions requested](#9-decisions-requested)
10. [Non-goals and constraints](#10-non-goals-and-constraints)
11. [Risks and mitigations](#11-risks-and-mitigations)
12. [Success metrics](#12-success-metrics)
13. [Validation plan](#13-validation-plan)
14. [Sources](#14-sources)

---

## 1. Executive summary

The Docs Hub (`addons/docs-hub/`) is a three-pane React documentation browser that already
ships a light/dark token system and a **partial** NV oOS Design System (NDS) bridge:
`main.css` maps a handful of `--nds-*` tokens into `--dh-*` (`--dh-accent-primary:
var(--nds-color-accent, #2563eb)`, `--dh-bg-primary: var(--nds-color-surface, #ffffff)`,
etc.) behind a `theme_source` (`auto | nds | plugin`) switch. But it **has no brand
identity of its own** — the header brand is a hard-coded literal "Docs" (`App.tsx:295`), there
is no logo rendering, no site/org title, no configurable accent beyond inherited NDS tokens,
no favicon/OG-image wiring on the SPA shell, and no way to drive the hub's appearance from a
site's brand kit. Its design tokens are scattered literals with no semantic/primitive
separation and no cascade-layer discipline.

Meanwhile the sibling **NV oOS Design System** addon (`addons/nvoos-design-system/`, 1.0.1,
wp.org-ready) is now a genuine brand-operations engine: a token registry
(`--nds-{group}-{id}`), a **Brand Kit** (`NV_oOS_Design_System_Brand_Kit`, option
`nvoos_nds_brand`, fields `name`, `tagline`, `sub_brand`, `logo_url`, `logo_dark_url`,
`icon_url`, `favicon_url`, `contact_email`, `voice`, `social`), a contrast auditor, DTCG
export/import, a Global Styles (`theme.json`) bridge, and 3 presets. The Docs Hub already
declares `org_name`, `org_logo_url`, `site_title`, `site_description`, and
`og_image_default` settings — and the SEO layer already consumes `org_logo_url` in JSON-LD
(`class-nvoos-docs-hub-seo.php:415`) — but the **SPA header never reads them**.

This proposal closes that gap with five named outcomes:

1. **Full NDS token adoption** — extend the `--dh-*` → `--nds-*` bridge from ~11 mappings to
   the complete semantic set (surface, text, border, accent, success/warning/danger,
   typography, spacing, radius, shadow, focus ring, motion), so the Docs Hub is visually
   indistinguishable from the rest of a Design-System-styled site.
2. **Brand kit integration** — consume `NV_oOS_Design_System_Brand_Kit::get()` (via a
   filter, so it works whether or not the addon is active) for the header logo (light + dark),
   site/org name and tagline, favicon, and the default OG image; fall back to the plugin's own
   settings (`org_logo_url`, `site_title`) and finally to a plain text brand.
3. **Branded header & chrome** — render a proper logo + wordmark link in the header
   (top-left per industry convention), accessible alt text, light/dark logo swap, configurable
   accent colour, a branded footer, and a branded pre-render/no-JS shell.
4. **Token architecture hardening** — two-tier tokens (primitive → semantic → component),
   cascade layers (`@layer reset, tokens, base, components, utilities`), `@property`
   registrations for animatable colour tokens, zero-FOUC theme bootstrap, and high-contrast /
   reduced-motion token blocks.
5. **WCAG 2.2 AA guarantee** — a contrast audit wired into the token set (text ≥4.5:1,
   large text and UI components ≥3:1, focus appearance, 24×24 CSS-px target size), accessible
   logo semantics (decorative logo alt rules), and keyboard-visible focus states.

This is a **presentation-layer** enhancement: no content-model, search, routing, or REST
contracts change. It aligns the Docs Hub with the design-system work already shipped in
Proposals 047/058/169 and with the UI-shell work tracked as G23 in Proposal 212.

---

## 2. Problem statement

### 2.1 The hub looks generic and cannot be branded

| Symptom | Evidence | Impact |
|---|---|---|
| No logo in the header | `App.tsx:295` renders `<span className="dh-header-brand">{ __('Docs') }</span>` — a literal | Operators cannot put their brand on the docs |
| Brand name not configurable | No `brand`/`logo` in the SPA config normalization (`index.tsx:66–110`) | "Docs" is the only ever-shown wordmark |
| Brand settings exist but unused by the UI | `org_logo_url`, `org_name`, `site_title`, `site_description` exist in settings + JSON-LD/SEO, not in the header | Split-brain brand: SEO says one thing, the page header another |
| No brand-kit awareness | Docs Hub never reads `NV_oOS_Design_System_Brand_Kit` (`nvoos_nds_brand`) | A site with a full brand kit still gets the plugin default look |
| Favicon/OG image not surfaced in the SPA shell | `favicon_url`/`og_image_default` not wired to the SPA document | Browser tab and social share show generic icons/blank |
| Accent is fixed | Only inherited `--nds-color-accent`; no plugin-native override | Can't match a brand without the Design System addon |

### 2.2 The token bridge is partial and un-layered

`main.css` maps only a subset of NDS tokens into `--dh-*`:
`--nds-color-accent`, `--nds-color-accent-hover`, `--nds-color-border`,
`--nds-color-surface`, `--nds-color-surface-hover`, `--nds-color-text-primary`,
`--nds-space-sm`, `--nds-space-md`, `--nds-font-family`, `--nds-transition-fast`
(asserted in `src/__tests__/tokens.test.tsx`). The rest — `--dh-bg-sidebar`,
`--dh-accent-secondary`, callout colours, radius, shadows, focus ring, dark-mode palette —
are hard-coded literals. There is no primitive/semantic layering, no cascade layers, no
`@property` declarations, and no high-contrast/reduced-motion token overrides.

### 2.3 Branding is not WCAG-audited

The header brand, logo (once added), focus ring, and accent-over-surface pairs are not run
through a contrast audit. There is no target-size guarantee for the header controls (WCAG
2.2 SC 2.5.8, 24×24 CSS px) and no logo alt-text convention.

---

## 3. Industry standards and best practices (2025–2026)

The following standards and conventions are the basis for the design below. They are
consistent with earlier NV oOS design-system research (Proposals 047/169) and current
web-platform guidance.

### 3.1 Design tokens & theming

- **Semantic tokens, never primitives, in components.** Components reference role tokens
  (`--color-surface`, `--color-text-primary`, `--color-accent`) and theme by swapping the
  semantic layer; primitives stay constant. Dark mode is **not** colour inversion — a
  deliberate dark palette is used (Proposals 047/169 already follow this).
- **Token naming describes role, not value** — `--color-text` not `--color-white`.
- **CSS custom properties are the runtime theming mechanism**; a single class/attribute
  toggle on the root swaps a whole theme. The Docs Hub already does this with `data-theme`.
- **Mode architecture**: define each mode explicitly (light, dark, high-contrast) — 2025
  token-structure guidance.
- **Cascade layers (`@layer`)** give explicit priority ordering and replace specificity
  wars; token layers come first, component rules later. Keep the top-level layer list small
  (`reset, tokens, base, components, utilities`).
- **`@property`** registrations make colour tokens animatable/interpolable and enforce type
  (used by the Docs Hub's existing transition tokens where applicable).
- **Zero-FOUC**: apply the stored theme before first paint (inline bootstrap), plus
  `prefers-color-scheme` as the default when no preference is saved.
- **WCAG 2.2 thresholds**: 4.5:1 normal text, 3:1 large text (≥18.66px regular or ≥14px
  bold) and 3:1 UI components/borders; **2.5.8 Target Size** minimum 24×24 CSS px
  (exceptions: inline, equivalent, user-agent, essential); **2.4.11 Focus Not Obscured** (sticky
  headers must not hide the focused element); **2.4.13 Focus Appearance** (AAA: focus
  indicator ≥2px and ≥3:1 contrast).
- **Logotypes are exempt from the contrast requirement** (WCAG 2.x non-text contrast note)
  — the logo itself is not audited, but the surrounding header text/controls are.

### 3.2 Documentation-site branding

- **Logo top-left in the global navigation** is the dominant, most-learned convention
  (NN/g findings referenced broadly; 2025 header-design guidance).
- **Sticky headers** should stay slim and opaque and never obscure a focused element
  (ties to WCAG 2.4.11).
- **Brand = logo + wordmark**, with a light/dark variant for theme parity and a compact
  mobile treatment; the wordmark is real text for accessibility/SEO, not baked into the
  logo image.
- **Favicon + OG image** complete the brand surface for the tab and social shares.

### 3.3 Accessibility for logos and chrome

- The **logo link** has an accessible name (site name); a decorative purely-visual mark
  uses empty alt so the link name isn't duplicated.
- Theme toggle, focus-mode, connect-menu, and assistant buttons meet the 24×24 target-size
  minimum and visible-focus requirement.
- Respect `prefers-reduced-motion` (docs-hub already emits a reduced-motion block; brand
  motion must honour it).

---

## 4. Current state — grounded in code

| Area | File / symbol | What exists today |
|---|---|---|
| Token CSS | `src/styles/main.css` §1 | `--dh-*` custom properties; ~11 map to `--nds-*` with local fallbacks; dark block explicit; `@supports (height:100dvh)` |
| Token constants | `src/theme/tokens.ts` | `TOKENS` map of `--dh-*` names (single source for TS) |
| Token tests | `src/__tests__/tokens.test.tsx` | Asserts the 11 NDS→`--dh-*` mappings; `theme_source="plugin"` literal palette; dark palette; focus ring |
| Theme source | `App.tsx:128`, `data-theme-source` attr | `auto | nds | plugin` (`THEME_SOURCES`) |
| Header | `App.tsx:286–320` | mobile menu, `<span className="dh-header-brand">Docs</span>`, search, focus toggle, theme toggle, assistant, connect menu |
| Header CSS | `main.css` `.dh-header-area`, `.dh-header-brand` | layout + simple bold brand text, no logo rules |
| Config normalization | `src/index.tsx:66–110` | whitelist of scalar config fields; **no** brand/logo/site-title fields |
| Settings (PHP) | `class-nvoos-docs-hub-plugin.php:370–431` | `site_title`, `site_description`, `org_name`, `org_logo_url`, `og_image_default`, `theme_source`, `default_theme` |
| Settings UI | `class-nvoos-docs-hub-settings.php` | fields for the above (General), `theme_source` select (`auto/nds/plugin`) |
| SEO/JSON-LD | `class-nvoos-docs-hub-seo.php:409–456` | `org_name`→Organization `name`, `org_logo_url`→`logo` |
| Shortcode config | `class-nvoos-docs-hub-shortcode.php:419–564` | passes `theme_source`, `theme`, etc. to `data-config`; filters `nvoos_docs_hub_theme_source` |
| Design System brand kit | `addons/nvoos-design-system/includes/class-nvoos-nds-brand-kit.php` | `NV_oOS_Design_System_Brand_Kit::get()` → `nvoos_nds_brand` (name, tagline, sub_brand, logo_url, logo_dark_url, icon_url, favicon_url, contact_email, voice, social); `export()`, `export_guide_html()` |
| Design System tokens | `class-nvoos-nds-preset-minimal.php` | `--nds-color-surface`, `color_text_primary`, `color_accent`, `color_border`, `space_sm/md/lg`, `radius_sm/md/lg`, `shadow_card`, `focus_ring_width`, `transition_fast/normal`, dark/hc variants |
| Contrast auditor | `class-nvoos-nds-contrast-auditor.php` | `audit_pairs()`/`derive_pairs()` (NDS side) |
| Proposal 212 G23 | `212-docs-hub-knowledge-base-parity-gap-analysis.md` | Records "no design-system token bridge for shortcode/block — `--dh-*` only" (partially closed by the current bridge) |

**Key finding:** the bridge exists but is minimal and the **brand identity is absent from the
SPA** even though the PHP settings and Design System brand kit both hold the data. The
integration work is therefore mostly *wiring + token expansion + header chrome*, not a
rewrite.

---

## 5. Gap analysis

| ID | Gap | Severity | Effort |
|---|---|---|---|
| B1 | Header shows literal "Docs" — no logo, wordmark, or site/org name from settings/brand kit | High | S |
| B2 | Brand settings (`org_logo_url`, `site_title`) are invisible to the SPA (not in `data-config` / `normalizeConfig`) | High | S |
| B3 | No read of `NV_oOS_Design_System_Brand_Kit` (logo light/dark, favicon, tagline) | High | S–M |
| B4 | NDS token bridge is ~11/50+ tokens; most `--dh-*` are literals | High | M |
| B5 | No primitive→semantic→component token layering; no `@layer`; no `@property` | Medium | M |
| B6 | No light/dark logo swap, no favicon/OG image from brand, no branded footer | Medium | S–M |
| B7 | No contrast audit of brand/accent pairs in docs-hub; no anchor/skip target-size check | Medium | S |
| B8 | No configurable plugin-native accent when Design System is inactive | Medium | S |
| B9 | Branded pre-render / no-JS shell not branded (router renders `.dh-prerender`) | Low–Medium | S |
| B10 | No high-contrast of token block beyond `@media (prefers-contrast)` if absent | Low | S |

---

## 6. Proposed architecture

### 6.1 Two-tier token model (extend, don't rewrite)

Keep `--dh-*` as the **component-facing** layer (so no component class churn) and make it a
*derived* layer over NDS/plugin **semantic** tokens:

```
--nds-* (semantic, from Design System)  ──fallback──▶  literal defaults
        │
        ▼
--dh-*  (docs-hub semantic, component-facing; existing names preserved)
        │
        ▼
.dh-* / React components (reference only --dh-*)
```

- Every component-facing `--dh-*` should resolve to an NDS var with a literal fallback
  (the pattern already proven in the first 11 mappings). Target: complete coverage of the
  colour, space, radius, shadow, typography, focus, and motion groups.
- `theme_source="plugin"` keeps the literal palette block (unchanged contract).
- Add **cascade layers**: `@layer dh.reset, dh.tokens, dh.base, dh.components, dh.utilities`
  — tokens first, components later; keep existing selector specificity behaviour unchanged
  by importing in that order.

### 6.2 Brand resolution chain (single helper)

A new `NV_oOS_Docs_Hub_Brand` PHP helper resolves the effective brand with a strict priority
chain, exposed to the SPA through the existing config pipeline and a new filter:

| Field | Priority |
|---|---|
| `logo_url` | `nvoos_docs_hub_brand` filter → settings `org_logo_url` → brand-kit `logo_url` → theme `custom_logo` → '' |
| `logo_dark_url` | brand-kit `logo_dark_url` → same as `logo_url` |
| `name` | settings `site_title` → brand-kit `name` → `org_name` → site name |
| `tagline` | settings `site_description` → brand-kit `tagline` → `''` |
| `favicon_url` | brand-kit `favicon_url` → settings (if added) → theme site icon |
| `og_image` | settings `og_image_default` → brand-kit `logo_url` → `''` |
| `accent` (optional) | `nvoos_docs_hub_brand_accent` filter → NDS `--nds-color-accent` → plugin default |

Only the addon-independent filter is new; the rest reuses existing settings and the Design
System brand kit getter. A filter (`nvoos_docs_hub_brand`) lets a brand plugin/code supply
the full array.

### 6.3 SPA contract changes (additive)

- Extend `normalizeConfig` (`index.tsx`) and `data-config` (`shortcode`) with a small
  `brand` object: `{ name, logo_url, logo_dark_url, favicon_url, accent }`. All optional —
  absent means current behaviour (plain "Docs" text), so **no breaking change**.
- `App.tsx` header: replace the literal span with a `<a className="dh-header-brand"
  href={home} aria-label={name}>` that renders the logo `<img>` (light/dark via
  `data-theme`/`prefers-color-scheme` or two `<picture>` sources) plus a text wordmark; when
  no logo is configured, render the name as text (existing behaviour).
- Add `data-brand` hook on the root for CSS accent overrides (`--dh-accent-primary`).
- ESLint/`jsx-a11y` already configured (`lint:a11y`); the logo must pass alt/role rules.

### 6.4 What does *not* change

- Manifest, search, routing, REST, WP-CLI, lint, analytics, feedback, assistant.
- Existing test contract for the 11 NDS mappings and `theme_source="plugin"` remains green
  (new mappings are additive assertions).

---

## 7. Workstreams and deliverables

### Workstream A — Brand resolution (PHP)

- `includes/class-nvoos-docs-hub-brand.php`: `get( array $overrides = [] )` returning the
  resolved brand; reads `get_option('nvoos_nds_brand')` defensively (addon may be inactive);
  applies `nvoos_docs_hub_brand` + `nvoos_docs_hub_brand_accent` filters.
- Wire the resolved brand into the shortcode's `data-config` (`brand` key) and the block
  attributes.
- Reuse the same helper from `class-nvoos-docs-hub-seo.php` so JSON-LD `logo`/`name` and the
  header agree (single source of truth).
- Sanitize with `esc_url_raw` / `sanitize_text_field`; never emit an unsanitized URL.

### Workstream B — Token expansion & architecture (CSS)

- Extend `main.css` §1 to map the full NDS semantic set into `--dh-*`.
- Introduce cascade layers (order-preserving) and `@property` registrations for animatable
  colour tokens.
- Add a **high-contrast** block (`@media (prefers-contrast: more)`) and keep the existing
  reduced-motion block.
- Zero-FOUC: confirm the theme bootstrap in `App.tsx`/`assets/dist` applies stored theme
  before paint (add if missing).
- Keep `TOKENS` in `src/theme/tokens.ts` in sync; add new names.

### Workstream C — Branded header, footer, chrome (React)

- Header logo + wordmark link (light/dark logo, alt semantics, top-left), accent override,
  and target-size compliance on header controls.
- Branded footer (org name, tagline, optional `contact_email`, `social`) rendered from the
  same brand object.
- Favicon injection for the standalone route pages (SPA/route mode) from `favicon_url`.

### Workstream D — Accessibility & contrast

- Add a docs-hub contrast check for the brand/accent pairs (text on surface, accent on
  surface, focus ring on surface) using the same thresholds as the Design System contrast
  auditor (4.5:1 / 3:1).
- Verify 2.5.8 target size for header controls and 2.4.11 (sticky header doesn't obscure
  focused element).
- Logo alt rule: decorative-only mark → empty alt with the link name supplying it.

### Workstream E — Settings, docs, tests

- Settings UI: expose brand fields already present + a preview; note Design System brand kit
  takes effect automatically when present.
- `README.md` filter table entries: `nvoos_docs_hub_brand`, `nvoos_docs_hub_brand_accent`.
- Tests: extend `tokens.test.tsx` (new NDS mappings), a new `brand.test.tsx` (resolution
  chain via config), a PHPUnit `test-brand.php` (resolution chain precedence + sanitization).
- `readme.txt` changelog + `CHANGELOG.md`.

---

## 8. Phased roadmap

| Phase | Theme | Effort | Deliverable |
|---|---|---|---|
| **0** | Brand resolution + config plumbing | 1–2 d | `NV_oOS_Docs_Hub_Brand`, `data-config.brand`, `nvoos_docs_hub_brand` filter, PHPUnit |
| **1** | Token expansion + cascade layers | 2–3 d | Full `--dh-*`→`--nds-*` mapping, `@layer`, `@property`, `tokens.ts`/tests |
| **2** | Branded header + footer + favicon | 2–3 d | Logo/wordmark link, light/dark swap, accent override, footer, favicon |
| **3** | Accessibility & contrast audit | 1–2 d | Brand contrast check, target-size/focus verification, logo alt rules |
| **4** | Settings, docs, tests, release | 2–3 d | Settings preview, README/readme.txt/CHANGELOG, full test pass, wp.org gate |

Total: **8–13 dev-days**. Phases 0–2 deliver the visible value; 3–4 harden and document.

---

## 9. Decisions requested

| # | Decision | Options | Recommendation |
|---|---|---|---|
| D1 | Brand data source precedence when both settings and Design System brand kit are set | (a) settings-first, kit-fallback (b) kit-first, settings-fallback | **(b) kit-first** (kit is the brand-ops source of truth), with the `nvoos_docs_hub_brand` filter able to override everything |
| D2 | Header brand link target | (a) docs home route (b) site home | **(a) docs home** (in-context), with a config to point to the site |
| D3 | Logo rendering | (a) single `<img>` + CSS `prefers-color-scheme`/`data-theme` swap (b) two `<source>` in `<picture>` | **(b) `<picture>`** for reliable light/dark without JS |
| D4 | Accent override mechanism | (a) inline custom property from config (b) generated class | **(a) inline `--dh-accent-primary` on root** (matches `styleVars` pattern) |
| D5 | Cascade layers | (a) adopt `@layer` now (b) defer | **(a) adopt** in Phase 1 (low risk, order-preserving) |
| D6 | Branded footer | (a) include now (b) defer to a later proposal | **(a) include** minimal footer (name/tagline/social) |
| D7 | Favicon from brand kit | (a) inject on standalone routes (b) leave to host site | **(a) inject** when `favicon_url` is set and route mode is on |

---

## 10. Non-goals and constraints

- **No new WordPress.org compliance risk** — everything is presentation-layer, GPL, no
  external calls, no new options that aren't sanitised; every phase passes the existing
  Plugin Check gate.
- **No breaking changes** — the `brand` config is optional; absent = current "Docs" text.
- **No theme bundling / theme.json writes** — brand styling lives in the plugin's own CSS
  and consumes Design System tokens when present.
- **No redesign of the three-pane layout, search, routing, or content model.**
- Brand assets (logo files, favicon, OG image) are supplied by the site operator; the plugin
  only resolves, sanitises, and renders URLs.
- Stays within the existing `--dh-*` namespace (no rename of component tokens).

---

## 11. Risks and mitigations

| Risk | Likelihood | Mitigation |
|---|---|---|
| Design System addon inactive on a site | High | Defensive `get_option('nvoos_nds_brand')` read + fallbacks; tests cover both states |
| Missing logo asset (broken image) | Medium | Only render `<img>` when a non-empty sanitised URL exists; text wordmark fallback |
| Light/dark logo mismatch (logo unreadable on one background) | Medium | `<picture>` light/dark sources + contrast note; operator supplies both |
| Cascade layers change specificity subtly | Low | Layer order mirrors current cascade; run full vitest suite + visual check |
| FOUC on theme switch | Low–Medium | Theme bootstrap before paint; verify in dev build |
| Token-name drift between CSS and `tokens.ts` | Medium | Extend the existing string-contract tests in `tokens.test.tsx` |

---

## 12. Success metrics

- 100% of component-facing `--dh-*` colour/space/radius/typography tokens resolve through
  NDS with a literal fallback (no stray literals in components).
- Header renders the configured brand (logo + wordmark) in light and dark modes; favicon
  and OG metadata surface on route pages.
- Contrast audit: all brand text/accent/UI pairs meet WCAG 2.2 AA (4.5:1 / 3:1).
- Target size: every header control ≥24×24 CSS px; focus indicator visible.
- Zero regressions in existing tests; new tests cover the brand chain + token expansion.

---

## 13. Validation plan

- **Unit (vitest)**: extend `tokens.test.tsx` for new NDS mappings; add `brand.test.tsx`
  for config resolution; snapshot header markup for logo/wordmark.
- **PHPUnit**: `test-brand.php` for `NV_oOS_Docs_Hub_Brand` precedence + sanitisation; reuse
  shortcode tests for the `brand` config key.
- **Accessibility**: `npm run lint:a11y` (jsx-a11y) + axe-core dev build (already wired in
  `index.tsx`) over light/dark/high-contrast.
- **Visual**: manual check of light/dark logo, favicon, footer, and accent override on the
  nvoos.pro deploy (per the existing docs-hub deploy playbook).
- **wp.org gate**: Plugin Check still 0 errors after each phase.

---

## 14. Sources

- W3C **WCAG 2.2** (2.5.8 Target Size, 2.4.11 Focus Not Obscured, 2.4.13 Focus Appearance,
  1.4.3/1.4.11 contrast, logotype exemption) — https://www.w3.org/TR/WCAG22/ ·
  https://www.w3.org/WAI/WCAG22/quickref/
- Design-token architecture 2025–2026: semantic-vs-primitive layering, mode architecture,
  cascade layers (`@layer`), `@property` — css-architecture.com; design.dev;
  userexperience/design-system guidance (see §3.1 references).
- Documentation-site/header branding: logo top-left in global nav, slim sticky headers that
  don't obscure focus targets, logo + wordmark, light/dark variants, favicon/OG
  (header-design 2025–2026 guidance).
- Internal: Proposal 047, 048, 058, 169 (Design System token registry, brand kit, contrast
  auditor, presets); Proposal 087 (Docs Hub island); Proposal 212 G23 + §6.10 (UI shell and
  token-bridge gap); `addons/docs-hub/src/styles/main.css`, `src/App.tsx`,
  `includes/class-nvoos-docs-hub-plugin.php`, `includes/admin/class-nvoos-docs-hub-settings.php`,
  `includes/class-nvoos-docs-hub-seo.php`;
  `addons/nvoos-design-system/includes/class-nvoos-nds-brand-kit.php`,
  `class-nvoos-nds-preset-minimal.php`, `class-nvoos-nds-contrast-auditor.php`.

---

## 15. Implementation status (0.17.0 — 2026-12-19)

Delivered in a single pass across Phases 0–4. Summary of what shipped vs. the original plan:

| Area | Delivered | Notes |
|---|---|---|
| Brand resolution (Phase 0) | ✅ `includes/class-nvoos-docs-hub-brand.php` (`NV_oOS_Docs_Hub_Brand`) | Resolution chain: `nvoos_docs_hub_brand` filter → settings → NDS Brand Kit (`nvoos_nds_brand`) → theme logo/site icon/name. `to_config()` ships only present keys. `nvoos_docs_hub_brand_accent` filter added and documented. |
| SPA config (Phase 0) | ✅ `build_config()['brand']` + `normalizeConfig.brand` + `manifest-client` type | Additive/optional; absent = current behaviour. |
| Token expansion (Phase 1) | ✅ `main.css` `--dh-*` → `--nds-*` expanded | Added text-secondary, success, warning, danger(literal), space-lg/xl, font-size sm/base/lg, line-height, radius-md, shadow card/hover, transition-normal, focus-ring, `--dh-accent-brand`. `tokens.ts` updated. |
| Branded header/footer (Phase 2) | ✅ `src/components/Brand.tsx` (`BrandLink`, `BrandFooter`) | Logo (light/dark swap via `data-theme`), wordmark, accent override `--dh-accent-brand`, branded footer (name/tagline/social/contact). Falls back to built-in "Docs". |
| High-contrast (Phase 3 partial) | ✅ `@media (prefers-contrast: more)` block | Borders/focus strengthened for light/dark. |
| Tests | ✅ `src/__tests__/brand.test.tsx` (8) · `tests/test-brand.php` (7) | Vitest 17 files / 119 tests green; PHPUnit 7/7; PHPCS clean; typecheck + eslint clean. |
| Build | ✅ SPA dist rebuilt (`assets/dist/docs-hub.{js,css}`) | — |
| Version/docs | ✅ 0.17.0 header + `Stable tag`; `readme.txt` + `CHANGELOG.md` + `README.md` filter table + upgrade notice | — |

**Deliberate scope trims (deferred, not regressions):**
- Cascade layers (`@layer`) and `@property` registrations were **not** adopted in this pass to keep the diff low-risk and audit-friendly; the token bridge remains a plain `--dh-*` block.
- Favicon/OG injection into route-mode `<head>` (`assemble_document`) and the branded pre-render/no-JS shell were **not** wired; the SPA reads `favicon_url` but no `<link rel="icon">` is emitted server-side yet.
- Header brand href uses `#/` (hash) or the route base (browser router) — the D2 configurable forum-target is not exposed as a setting yet.

**Follow-ups (small, optional):** wire favicon/OG `<link>` into `NV_oOS_Docs_Hub_Router::assemble_document()`; expose a brand settings preview in the admin; adopt `@layer` if the stylesheet grows.
