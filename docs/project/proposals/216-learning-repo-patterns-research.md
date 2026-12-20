# 216 — Research & Industry-Standards Notes

**Companion to:** [`216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md`](216-learning-repo-patterns-eca-shopify-astro-forge-bridge-proposal.md) · [`216-learning-repo-patterns-implementation-plan.md`](216-learning-repo-patterns-implementation-plan.md)
**Date:** 2026-12-20
**Method:** source-level read of the repos (`src/` components, hooks, data modules, `tailwind.config.js`, `package.json`, READMEs) fetched 2026-12-20; cross-referenced against the repo's existing proposal set (092, 104, 105, 106, 107, 108, 110, 136, 137, 163, 171) and against current headless-commerce / catalogue-UX industry practice.

---

## 1. Repo inventory (as read)

### 1.1 `SelvanaNassar/Shoply` (21 commits, last updated 2026-09-09)
- `package.json`: react 19.2.8, react-dom, react-router-dom 7.18.2, vite 8.2, tailwindcss 3.4.19, lucide-react, react-toastify, json-server ^1.0.0-beta.15 (dev mock), eslint 10.
- `src/Contexts/CartContext.jsx` — add/minus/delete/clear; quantity merge; derived `subtotal`, `shipping` (free at $50), `discount` (≥12%), `total`; guarded localStorage hydration.
- `src/hooks/`: `useProducts` (fetch + loading/error/retry), `useCategories`, `usePagination` (slice, 9/page), `useSort` (price↑↓, rating, discount↑↓).
- `src/components/`: Button, CategoryCard(+Skeleton), CategoryDetails, EmptyState, ErrorState, FormatCategory, NavBar, NavLinkButton, PaginatedList, Pagination, ProductCard(+Skeleton), ProductDetails(+Skeleton), RatingStars.
- README scope: auth, real payments, production backend explicitly *out of scope*.

### 1.2 `SelvanaNassar/misk-menu` (8 commits, last updated 2026-12-11)
- React + Vite + Tailwind; static `src/data/{dishes,categories,restaurant}.js`.
- `src/data/dishes.js`: 40 records, 8 categories; fields `id, categoryId, name, description, price, image, tags[], allergens[], prepTime, isFeatured, isPopular, isAvailable`.
- `src/data/categories.js`: `id, name, description`.
- `src/components/menu/DishDetails.jsx`: accessible modal (role/aria-modal/aria-labelledby), Escape close, body scroll lock, backdrop close, quantity stepper clamp, disabled when unavailable, `price*quantity`, allergen block with explicit empty-state text.
- `tailwind.config.js`: full semantic token set — colours (espresso `#211811`, walnut `#392719`, gold `#C99A58`, champagne `#E8C58F`, ivory `#F6F0E6`, beige `#EDE3D4`, sandstone `#DFD0BC`, olive `#758064`, terracotta `#8C493A`, clay `#B77B62`, text-primary/secondary/muted/light, border), fonts (display Cormorant Garamond / body DM Sans), `maxWidth.container`, radius + transition tokens.
- README: "In Development"; cart is "What's Next" (not yet implemented).

### 1.3 `SelvanaNassar/Learnify-react` (8 commits, last updated 2026-09-05)
- CRA (`react-scripts` 5), react 19.2.7, react-router-dom 7.18.1, react-toastify, json-server; `db.json` in repo + `public/courses.json`.
- `src/authContext/AuthContext.js`: `AuthContext` with `user` persisted to `localStorage` (`JSON.parse` on load), `login(userData)`, `logout()`.
- `src/privateRoute/PrivateRoute.js`: reads `user` from `AuthContext`; if absent `<Navigate to=""/>` (React Router 7), else `<Outlet/>`. Composed in `App.js` as `PrivateRoute` layout route → `Layout` → protected routes (`/home`, `/course/:id`).
- `db.json` course record: `id, title, teacher, price, category, photo, description, duration, lessons, level, language, students`.
- Features: simulated login, course list, search-by-title, category filter, dynamic course detail, protected routes, toast notifications. README: no real backend/auth; auth is simulated; future = real auth, profiles, progress tracking.
- Test scaffolding only (`App.test.js`, `setupTests.js` — CRA defaults).

---

## 2. Industry standards the patterns align with

- **Headless catalogue UX — structured records, explicit optionality.** Modern headless commerce (Shopify Storefront API, Medusa, Saleor) models product/menu items as typed records with optional fields and *facets*; the UI must degrade gracefully when a field is absent. misk-menu's explicit "No allergen information listed." is the customer-facing form of the "never render a guess" rule — the same hard rule Proposal 163 states for ECA ("a parent acting on a wrong time is a safeguarding incident, not a bug").
- **Cart math as derived state.** React/commerce practice (and every mature store engine) computes subtotal/shipping/discount/total as *derived* values from line items rather than stored — Shoply's `CartContext` does exactly this. Stores that *persist* totals drift; derived totals test cleanly. This is the shape the storefront's checkout-handoff (106 §4.2) and embedded-checkout (110) tracks should document.
- **The four UI states.** Loading (skeleton), empty, error (with retry), content is the accepted baseline for data-driven UIs and is an accessibility/perceived-performance requirement (CLS-safe skeletons). Shoply ships all four as components; the Astro storefront/Forge templates should assert them (their absence is a recurring QA finding).
- **Accessible modal/dialog.** `role="dialog"` + `aria-modal` + labelled-by + Escape + focus/scroll discipline is the WAI-ARIA Authoring Practices dialog pattern; misk-menu implements the visible parts (Escape, backdrop, scroll lock). Note: focus-trap is the missing piece — the proposal should say "match the pattern *and* add a focus trap", not copy blindly.
- **Design tokens: core → semantic → theme block.** The DTCG/ADS model the repo already uses (095/097/104 §P1) has an independent, small-scale confirmation in misk-menu's `tailwind.config.js` (semantic colour names, not raw hexes scattered in components). It strengthens the case for the missing Tailwind-v4 `@theme inline` bridge that lets Forge templates consume an ADS token set the way misk-menu consumes a hand-written one. **Two authorities already exist:** the WordPress **NDS addon** (`addons/nvoos-design-system`, `--nds-*`, presets + DTCG import/export + contrast auditor + brand kit + Global Styles + email templates) and the storefront **ADS** (`examples/nvoos-astro-velocity/src/tokens`, `--ads-*`, `@theme inline` bridge). A donor palette should be expressed in both, kept in sync (implementation plan §5).
- **Catalogue discovery primitives.** Search + sort + paginate + category facets (Shoply) is the same facet vocabulary the ECA front-end (163) and the storefront catalogue (104/107) need; use Shoply as a *fixture-sized* reference for list/empty/error behaviour.

---

## 3. Mapping table (condensed)

| Pattern | Source | Target proposal | Kind |
|---|---|---|---|
| Structured record + optional fields + explicit-empty fallback | misk-menu | 163 (ECA), 136/137 (Forge content rule) | spec note |
| Accessible detail modal + quantity stepper | misk-menu | 163 (activity detail) | spec note |
| Facts grid (time/prep/availability/cost) chips | misk-menu | 163 | spec note |
| Derived cart math (subtotal/shipping/discount/total) | Shoply | 106/108/110 | pure module + note |
| Guarded localStorage persistence | Shoply | storefront cart/favourites | note |
| Loading/empty/error/retry hook triad | Shoply | 104/107/108 | note |
| Pagination + sort + category facets | Shoply | 104/107 (catalogue lists) | note |
| Semantic token set (colours/fonts/radius) | misk-menu | 097/104 §P1 (tailwind-v4 bridge), 095, NDS addon (preset) | reference fixture → P3 |
| Section/band primitives | both | 136/137 | reference fixture |
| Favourites / wishlist | Shoply | optional additive (post-v1) | future |
| Layout-route guard (gated route subtree) | Learnify | 163 (deferred, post-accounts) | deferred note |
| Simulated localStorage auth | Learnify | — | **anti-pattern, do not adopt** |

---

## 4. Why not a delivery option (decision rationale)

- The delivery stack (Astro CMS / WP|Laravel / Astro Frontend) is backed by a **contract** (`nvoos-commerce/v1` / Payload envelope), a **generator** (Forge), a **managed runtime** (Velocity storefront + `/mcp`), and **gates** (fixtures, parity, axe, LHCI). The learning repos have none of these.
- Adding them as options would create a fourth frontend to maintain and would blur the "one contract, many renderers" invariant (092 §2.3, 171, 174 boundary).
- Their value is *pedagogical clarity* — small, readable implementations of patterns the existing stack needs to encode as presets/templates/notes. That is a documentation-and-preset contribution, not a product line.

---

## 5. Caveats / open questions

- **Licence:** neither repo declares a licence → reference-only; confirm before any reuse.
- **Repo volatility:** both are learning projects; the written mapping (this pair of docs) is the durable artifact, not the URLs.
- **Brand specificity:** misk-menu's palette is brand-specific; use as a *reference* token set, never as ADS defaults.
- **Missing pieces to add when harvesting:** focus trap and `aria-describedby` on the modal; real contract binding (no mock data); SSR/cache discipline; tests.
- **Auth caveat (Learnify):** client-side `localStorage` user flag + `PrivateRoute` is a UI gate only; server-side capability/middleware must own the real boundary. Recorded as an anti-pattern, not adopted.
