# Proposal 121 — scroll-behavior pass (2026-11-06)

`docs/project/proposals/121-forge-scroll-behavior-proposal.md`. The rebuild
was static while the source moves. `analyzeScrollBehavior` (design.ts) walks
**EVERY element** of the rendered homepage (the per-div loop), classifies
sticky / reveal / parallax, and the template rebuilds the motion with a
**CSS-native `@supports` runtime** — no JS, no new dependency:

- **Signals:** `aux-appear-watch-animation` + `aux-{effect}` classes (the
  Phlox system; effect name-mapped to fade-up/down/left/right, scale-up,
  blur, unmapped → fade); `aux-parallax-section`; `aux-logo-sticky` /
  `aux-top-sticky` / header-scoped `elementor-sticky` → the `headerSticky`
  flag; Elementor Motion Effects via the `data-settings` JSON
  (`motion_fx_motion_fx_scrolling: yes` + `motion_fx_*_effect: yes` →
  parallax with `motion_fx_translateY_speed.size`; non-scrolling motion →
  reveal); `elementor-invisible` → reveal; CSS facts
  (`position: sticky|fixed`, `background-attachment: fixed`) resolved
  against the element's own id rule.
- **Roll-up:** behaviors attach to the containing `elementor-top-section`
  id (a parallax COLUMN inside the hero makes the rebuilt hero section
  parallax) — the renderer only wraps top-level sections. A section-stack
  during the walk tracks the current top-section id.
- **Emission:** `profile.design.behavior` → `behaviors.generated.ts`;
  `DesignRenderer` adds `ds-reveal ds-reveal--{effect}` / `ds-parallax`
  (with `--ds-parallax-range` scaled by speed) / `ds-sticky`;
  `Base.astro` toggles `.site-header--sticky`. global.css: view() timelines
  for reveals, scroll(root) for parallax, all gated on `@supports` +
  `prefers-reduced-motion`, the finished state as the default (the golden
  rule). Verified live on jayainc: sticky header + 5 parallax bands + 2
  reveal bands, zero JS.
- **Gotchas (each cost a fix 2026-11-06):** the motion_fx key regex must be
  case-insensitive (`motion_fx_translateY_effect` has a capital Y);
  `renderBehaviorsGenerated` must emit the `entries: [` opener (the first
  cut emitted `],` with no opener — the e2e's astro check caught it with
  `ts(2695)`); the `data-settings` JSON is entity-encoded (`&quot;`) —
  decode before `JSON.parse`.
- **The 2026-11-12 element pass (do not regress):** `aux-parallax-section` is a
  CONTAINER, not motion — Phlox's `AvertaParallaxBox` returns when it has no
  `aux-parallax-piece` targets (jayainc: 24 markers, 2 real pieces → only the
  About band is parallax). Pieces carry depth/origin/off + Elementor
  direction/speed/range/devices; the renderer emits per-media
  `--ds-parallax-from/to` rules with the source's `off`/device gate, and mounts
  ALL behaviors for a band (the old single `find` dropped one when a band was
  both reveal and parallax). `.ds-lede` is content-width except in centered/
  hero bands. Full contract:
  [`reference/parallax-element-pass.md`](reference/parallax-element-pass.md).
- **The CSS minifier can silently kill every scroll animation (cost the
  jayainc parallax 2026-11-06):** Chrome (as of 157) drops the ENTIRE
  `animation` declaration when a timeline value (`scroll()`/`view()`)
  appears inside the SHORTHAND — `animation-timeline` must stay a separate
  longhand. Vite 8 defaults to **lightningcss** when present (astro pulls
  it transitively) and lightningcss 1.33 merges the longhand back into the
  the deployed jayainc build lost all 5 parallax bands + both
  reveal bands to exactly this. The template's `astro.config.mjs` pins
  `vite.build.cssMinify: 'esbuild'` (esbuild preserves the longhand) —
  and the template devDeps must carry the `esbuild` package (Vite imports
  it at build time for that path; missing it fails the build); the
  e2e gate asserts `animation-timeline:scroll(root)` + `:view()` survive
  the built bundle and no timeline lands inside a shorthand. Never switch
  the minifier (or "optimize" those rules into one shorthand) without
  re-checking that gate.
- **Gotchas (each cost a fix 2026-11-06):** a bare `theme = themeFor(...)`
  assignment inside the DesignRenderer map is an implicit-global in strict
  ESM → `ReferenceError: theme is not defined` at PRERENDER (use `const`);
  `trimLadder` (bottom/top ends) survives for radii only — fonts/spacing
  are band-aware now; the vision layer 400s on oversized screenshots
  (qwen2.5vl rejected a 1440×6383 full-page capture) — resize dropped
  artifacts to a ≤2048 long edge first (sharp is in the forge devDeps via
  astro); a detached `astro preview` holds the target dir — re-scaffold
  `--overwrite` fails EBUSY until the preview PID is killed (`netstat -ano |
  grep <port>`).
