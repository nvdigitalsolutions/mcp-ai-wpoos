# 172 — Forge Brand & Composition System

- **Status:** Proposal — Phase 0 partial (shipped in the VSL repair, see §6)
- **Research:** [172-forge-brand-composition-system-research.md](172-forge-brand-composition-system-research.md)
- **Owner surfaces:** `examples/nvoos-astro-forge`, `addons/nvoos-design-system`, `packages/nvoos-design-import`
- **Related:** 096 (Astro Forge), 126 (shared design-import core), 139/140 (media policy), 169 (NDS brand ops)

## 1. Problem

The forge answers *"can we reproduce this site's structure exactly?"*. It does not
answer *"does the result look designed?"*. Those are different questions, and the
Virtually Sri Lanka rebuild produced a technically faithful page with six
composition defects and an incomplete brand contract (research §4).

Three things are missing:

1. **Vocabulary.** There is no shared name for *gutter*, *balance*, *rhythm*,
   *lane split*, so every fix is bespoke.
2. **A pinned composition tier.** Measured facts and design intent share a slot,
   so correcting an unbalanced source means editing generated output by hand.
3. **A complete brand contract.** The DTCG semantic layer can ship with holes, and
   a hole renders as whatever the template chose.

## 2. The model

### 2.1 Token tiers (adopt NDS, do not invent)

```
primitive  →  palette.roles.*            (measured: #dd3333, #000000, #ffffff)
semantic   →  surface · ink · muted · accent · accent-ink · cta · cta-ink
              line · line-strong · focus-ring · success · warning
component  →  only on divergence (cta-pad, cta-radius, panel ink)
```

The forge's `tokens.dtcg.json` maps 1:1 onto the NDS semantic ids
(`color_surface`, `color_text_primary`, `color_accent`, `color_accent_hover`,
`color_border`, `color_border_strong`, `color_focus_ring`) so a forged site can be
imported into `/addons/nvoos-design-system` or the ADS with **no translation
layer**. The semantic tier is authoritative; primitives exist only to feed it.

**Rule:** a semantic role that the template can render *must* be present. Absence
is a failure, never a default.

### 2.2 Composition vocabulary

| Term | Definition | Forge expression |
|---|---|---|
| **Measure** | max content width of a band | `measure` |
| **Gutter** | side padding inside a band | `paddingX` |
| **Lane** | one column of a band's row | `columns[].width` (%) |
| **Lane split** | the ratio between lanes | `columns[]` (thirds / halves / golden) |
| **Lane gutter** | padding *inside* a lane, so copy never touches its panel | `box['elementor-widget-wrap']` |
| **Rhythm** | vertical spacing scale | `design.spacing.scalePx` (4/8/16/24/48) |
| **Balance** | distribution of leftover height in a fixed-height band | `valign` |
| **Anchor** | the visual entry point of a band (eyebrow → h1 → lede) | `eyebrow`, `titleText` |
| **Panel** | a lane that paints its own surface | `columns[].bgColor / bgImage / ink` |

**Balance rule.** A band with a measured height has exactly three correct states:
`start` (the source top-aligns deliberately), `center` (even), or `biased`
(≈45% top / 55% bottom, the optical centre). "Start with the remainder dumped at the
bottom" is the defect state the current build produces by default.

**Lane-split rule.** Use thirds when the composition has a clear hero lane
(media or a coloured panel); halves for a symmetrical comparison; golden (≈38/62)
only when a lane's content is materially heavier. Never derive split ratios from the
builder's `col-33` class — measure the rendered widths (the source's 432/432/571 is
not "thirds").

**Gutter rule (proximity).** Internal lane padding < the gap between bands.
Minimum 24 px at desktop, 20 px at mobile, expressed in `rem` so it survives 200%
zoom (WCAG 1.4.4).

**Rhythm rule.** Band-level spacing resolves to the 8 pt scale ±1 px. A band's
`padding` and `margin` must both sit on the scale; a 100 px band padding plus a
150 px margin is legitimate, 37 px is not.

## 3. Pipeline

The end-state workflow the forge should express as **one command per stage**, each
stage writing a fact the next stage reads:

```
analyze ──► decide ─────────► forge ─────────► compose ─────► deploy ────────► brand
(measure)   (CMS? form?)      (structure)      (pins+audit)    (static|managed)  (NDS sync)
```

1. **analyze** — measure bands, tokens, assets (already shipped).
2. **decide** — emit an explicit, reviewable decision record:
   - *CMS:* `materialized` (content snapshot, no CMS), `bridged` (live WP REST), or
     `hybrid` (snapshot + revalidate). Already modelled in `renderDeployConfig`;
     needs to be surfaced as a first-class question with a default and a rationale.
   - *Form:* `direct` (BFF → provider), `bridge` (WP REST), `none`. Already modelled
     in `forms.delivery`; needs the same treatment.
3. **forge** — scaffold the Astro app (already shipped).
4. **compose** — apply composition pins and run the gates (§4).
5. **deploy** — `static` or `managed` (Velocity), with the mirror-branch handoff
   that already exists.
6. **brand** — import the emitted `tokens.dtcg.json` into NDS/ADS so the brand is
   owned centrally, not re-derived per site.

**Hand-deploy is a reviewed exception, not a fork.** When a source's builder does
something the forge cannot express (legacy Elementor sections, one-off panels), the
hand-deploy adds *structure* — it does not get to invent *brand*. The brand layer
(§2.1) is always the same artifact.

## 4. Gates (fail closed)

| Gate | Rule | Failure mode |
|---|---|---|
| **Token completeness** | every audited semantic role is present | hard failure (shipped: `ContrastAudit.missing` now counts as a failure) |
| **Contrast** | 4.5:1 text / 3:1 non-text, light + dark + high | hard failure in `designAudit: strict` |
| **Balance** | a band with `min-height` and content < floor must declare `valign` | warning now; hard failure behind `designAudit: strict` |
| **Lane overflow** | no lane's content exceeds its floor without a matching band growth | warning |
| **Rhythm** | band padding/margin on the 8 pt scale ±1 | warning |
| **Asset integrity** | zero absolute URLs to the source host in the profile | hard failure (partially shipped) |

Gates run in `compose`, so a hand-deploy and a generated build are judged
identically.

## 5. Phases

### Phase 0 — Composition pins *(partially shipped)*
- `section.valign: 'start' | 'center'` → `justify-content: safe center`. **Shipped.**
- `section.box` pin merging over `bandFacts.box`. **Shipped.**
- `section.rowLayout` pin; grid honours `align: stretch`. **Shipped.**
- `columns[].bgFit` (`cover` default for a declared lane photo) + centre crop. **Shipped.**
- Lane ink applied to text/raw bands. **Shipped.**

### Phase 1 — Brand contract completeness
- Emit the full semantic role set (§2.1); derive `focus-ring` from `accent`.
  **Shipped.** Remaining: `accent-hover` derivation (darken 8–12% L) and
  `surface-alt`.
- `contrastAudit.missing` counted as a **failure** and surfaced in the manifest.
  **Shipped.**
- Add `tokens.dtcg.json` conformance test: required roles present, DTCG `$type` on
  every group, no absolute URLs.

### Phase 2 — Decision record
- Emit `decision.json` (CMS mode, form mode, deploy mode) with the rationale and
  the cost/risk of each alternative; surface it in the forge README and the
  manifest. No silent defaults.

### Phase 3 — `compose` stage + gates *(static half shipped)*

`forge compose <profile> --target <dir>` runs the deterministic, browser-free gates
and writes `verify-artifacts/composition.json`:

| Check | Code | Severity |
|---|---|---|
| Token contract: required semantic roles present and hex | `tokens.missing-role`, `tokens.missing-semantic-layer` | error |
| Token contract: optional roles absent (one line, not one per role) | `tokens.missing-optional-roles` | warn |
| Dead CMS paths (`wp-content` / `wp-includes`, absolute or root-relative) | `assets.dead-cms-path` | error |
| Height floor with no vertical intent | `band.unbalanced-height` | warn |
| Band padding/margin off the 4 px half-step (±1 px) | `rhythm.off-scale` | warn |
| Painted lane with no `box` gutter | `band.flush-lane` | warn |

`--strict` promotes warnings to failures. Still to add (Phase 3b, needs Playwright):

- **CSS-applied** — the load-order guard. Assert that a global rule (e.g.
  `.ds-section-wrap` display) actually resolved on a rendered page, which is the
  deterministic form of the false alarm that cost the most time in the VSL
  session (research §4).
- **Live balance** — measured dead space per band, rather than the static
  "declared an intent" proxy.
- **Element-surface contrast** — the measure-then-fix pass (§4), which is what
  would let the band-type guard use the true 4.5:1 threshold safely.

Also still open: promoting `designAudit: strict` to the default for new sites.

### Phase 4 — Brand handoff
- `forge brand export` emits an NDS-importable bundle (tokens + brand kit stub +
  contrast report), so the same tokens drive web, block editor, email and ADS.

### Phase 5 — Methodology in the skills
- Add the §2 vocabulary to `mcp-ai-wpoos-astro-forge` and the `design-*` skills, so
  an agent reviewing a forged site names the defect before fixing it.

## 6. Shipped in the VSL repair (2026-11-29)

| Change | File |
|---|---|
| `valign` pin + `justify-content: safe center` | `lib/types.ts`, `lib/scaffold.ts`, `templates/blog/src/components/design/DesignRenderer.astro` |
| `box` pin merging over measured box facts | `lib/scaffold.ts`, `lib/types.ts` |
| `rowLayout` pin; grid honours `stretch` | `lib/scaffold.ts`, `lib/types.ts`, `DesignRenderer.astro` |
| `columns[].bgFit` (default `cover`) + centre crop | `lib/types.ts`, `lib/geometry.ts`, `lib/scaffold.ts` |
| Lane ink for text/raw bands | `DesignRenderer.astro` |
| `safe center` for `.ds-section-wrap--centered` | `templates/blog/src/styles/global.css` |
| Complete DTCG semantic layer + `focus-ring` | `lib/scaffold.ts`, `lib/design.ts` |
| Missing token = contrast **failure** | `lib/contrast.ts` (+ `packages/nvoos-design-import/src/contrast.ts`) |
| `forge compose` composition/brand gate + report | `lib/composition.ts`, `scripts/forge.mjs`, `tests/composition.test.ts` |

## 7. Acceptance

A forged site is **brand-complete** when:

1. `tokens.dtcg.json` contains every role in §2.1 and imports into NDS unchanged.
2. Every audited contrast pair passes at 4.5:1 (text) / 3:1 (non-text) in
   light, dark and high-contrast modes.
3. No band has > 8 px of unexplained vertical dead space, and every band with a
   `min-height` declares a balance.
4. No lane's copy touches its panel edge.
5. Zero absolute URLs to the source host survive.

Virtually Sri Lanka currently meets 1, 2 (measured), 4 and 5; 3 holds except for
`bfaba9f`, which carries an intentional 100/130 optical bias.
