# Proposal 114 — design rebuild (shipped 2026-11-05)

The forge never replicates a source's markup: it extracts the design
LANGUAGE (098-style) and rebuilds the presentation with the ADS — semantic
content model → design components → full token theme → verified parity.
Proposal: `docs/project/proposals/114-forge-design-rebuild-proposal.md`
(+ `-research.md` — DTCG 2025.10, Style Dictionary theming, CI contrast
gates, visual-regression practice).

- **`lib/design.ts`** — the forge design-import module: `fetchDesignInput`
  (homepage + ≤6 same-origin stylesheets, bounded, SSRF-guarded by the
  caller), `analyzeDesignInput` (deterministic: Elementor/theme CSS-var
  roles with confidence + unassigned pool, type pairing + px scales, spacing,
  radii, shadows, component vocabulary, adaptation brief),
  `analyzeBuiltCss` (the verify-side extraction), `designToTokens` (role→
  `--forge-*` map; accent-ink by contrast, not threshold), `suggestContrastFixes`
  (one-token fixes from the source's own pool), `scoreParity` (role distance,
  family/scale/spacing overlap, order-independent concept signature — never
  pixel parity).
- **`lib/semantic.ts`** (vendored into generated projects) — the builder-
  structure classifier: Elementor widget sections + `wp-block-*`/`vc_*`
  markers → typed sections (hero/feature-grid/icon-list/testimonial/
  logo-cloud/cta/gallery/text/raw) with text/media slots. Only splits
  ALREADY-SANITIZED HTML; emits substrings + escaped text, never new markup.
  Elementor-widget-less documents stay on the post-body raw path.
- **Profile `design` block (v2)** — `types.ts` `ForgeDesign`; written by
  `forge analyze --design` (CLI) or the MCP `design_apply`; scaffold merges
  defaults ← design-derived ← explicit `tokens` (`mergeTokens`), writes
  `src/lib/design.generated.ts` (deterministic), and audits WCAG pairs via
  the shared `contrastAudit` (light + dark + high; `line-strong` is the
  3:1-audited border token, the ADS additive). `--strict-contrast` →
  manifest `designAudit: strict` → the build-time `/design-audit.json`
  endpoint THROWS on failures (contrast cannot creep back).
- **Template:** `src/components/design/` (DesignRenderer + Hero/FeatureGrid/
  IconList/Testimonial/LogoCloud/Cta/Gallery/TextBlock/SectionLinks), wired into
  `[slug].astro` / `posts/[...parts].astro` / `index.astro` via the
  sanitized body — **the body string must be extracted in getStaticPaths**
  (props are serialized; the store's `rendered` object does not survive the
  trip; `entry.body` is never populated). Plain Gutenberg prose and
  non-builder content render identically to before (the e2e XSS/embed/rich-
  content gates pin this).
  **Band-level CTAs:** `slots.links` is a superset that also carries card
  links, so a component rendering only `items` drops the band's own button
  (jayainc's products band shipped without its "ALL SERVICES" CTA). Every
  grid/list component mounts `SectionLinks`, which renders the leftovers as
  `.ds-section-links > .ds-button`; it filters against links already visible
  inside `items`, so a card CTA never renders twice.
- **`forge verify <profile> --target <dir>`** — re-extracts the built CSS
  bundle and scores parity (default threshold 0.6). Parity is LANGUAGE parity
  (roles/scale/spacing), never pixels; three gates now cover what it cannot
  see:
  - `verify` (always) — **fact consumption** via `lib/fact-audit.ts`: every
    fact a band declares must leave its marker in that band's built HTML.
    This is what catches a component that never received the section theme
    (Found by the audit: `FeatureGrid` and `IconList` both silently dropped
    `titleStyle`/`titleDivider`/`titleAlign`.) `--strict-facts` makes it fail.
  - `analyze --geometry` + `verify --geometry` — **box geometry** via
    `lib/geometry.ts`: measures each band at 1440/834/390 into
    `profile.geometry`, then diffs the build against it (warn at tolerance,
    fail at 2×; `--geometry-limit` caps output). Box metrics survive font and
    anti-aliasing differences, so no pixel thresholds or Docker font pinning.
    A 903px card from a missing `height: auto` is invisible to CSS review and
    obvious here. It also measures each COLUMN's height, `attachment` and
    `size` — a 700px fixed photo beside 946px of copy is a fact the sanitized
    markup cannot carry — and each CAROUSEL's slides-per-view, gutter and dot
    count (a slider's `items` lives in its JS options). See
    `reference/band-geometry.md` §11–§12.
  - Extraction now reads `@media` bodies (`rulesInMedia`) for `margin-top`/
    `margin-bottom`: a band flush on desktop but pulled on tablet/mobile is
    captured as `{ desktop, tablet, mobile }`, not flattened. An inline margin
    outranks the media queries, so a device map is emitted as CSS only.
  MCP: `design_apply` (write, open-world policy like site_analyze) +
  `design_verify` (read). Wizard: `--design` + the `confirmDesign` clack
  hook (TTY-gated; non-TTY applies deterministically).
- **Gotchas (each cost a fix 2026-11-05):** htmlparser2's `handler.root` is
  the DOCUMENT — its `.children` are the top-level nodes; the analyzer must
  skip generic families (`ui-monospace` etc.) or the built bundle's
  `font-family:ui-monospace,…` code rule wins the pairing rank; scale/spacing
  px signals live in `--forge-scale-*`/`--forge-space-*` VAR VALUES, not in
  `font-size:` declarations — harvest both forms; `.ts` endpoint files have
  NO frontmatter fences (a leading `---` is a syntax error); `fetchDesignInput`
  is polite — a throttled source (jayainc served 14.8s responses after
  repeated analyzes) is a slow BUILD, not a bug (WpClient already times out
  at 15s).
