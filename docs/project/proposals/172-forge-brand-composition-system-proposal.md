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

```text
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

```text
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
  **Shipped.** `surface-alt` is a template default; `accent-hover` is derived
  (accent darkened 8% L, §8).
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
| Dead CMS paths (`wp-content` / `wp-includes`, absolute or root-relative) in an ASSET context (img/source/video/link-icon/meta-image/CSS `url()`/JSON-LD) — never an `<a href>` link | `assets.dead-cms-path` | error |
| Height floor with no vertical intent | `band.unbalanced-height` | warn |
| Band padding/margin off the 4 px half-step (±1 px) | `rhythm.off-scale` | warn |
| Painted lane with no `box` gutter | `band.flush-lane` | warn |

`--strict` promotes warnings to failures. **Phase 3b shipped** as `--rendered`
(needs Playwright): it serves the build (or takes `--url`) and adds three browser
checks — `lib/rendered-audit.ts`:

| Check | Code | Severity |
|---|---|---|
| External CSS applied (`--forge-ink` resolves on `:root`) | `render.css-not-applied` | error |
| Stylesheet links exist but no rules are readable | `render.stylesheet-blocked` | error |
| Live dead space (`min(top,bottom)` ≤ 16px and the other > 48px) | `render.unbalanced-band` | warn |
| Element-surface contrast (each text node vs the surface it paints on, size-aware) | `render.contrast` | error |

Two behaviours matter more than the checks themselves:

- **The CSS-applied guard short-circuits the rest.** A default-styled page fails
every measurement, and reporting those failures buries the real cause. This is
the deterministic form of the 2026-11-29 false alarm.
- **A photo surface is INDETERMINATE, not white.** The contact band paints a
full-bleed photo; treating it as the page's near-white background produced two
false 1.05:1 "failures" on legible white copy. Samples over a `background-image`
are marked `photo` and skipped.

Still to add: promoting `designAudit: strict` to the default for new sites.

### Phase 3c — measure→fix *(shipped)*

`compose --rendered --fix` closes the loop the audit opens (`lib/ink-fix.ts`):
the browser can see the surface each element actually paints on, so the tool can
propose — and write — the compliant ink the scaffold could never derive.

- `--fix-dry-run` prints the plan; `--fix` writes `sections[].type.body.color` /
  `type.eyebrow.color` and records the measurement in `pins[]`.
- The role comes from the element's class (`ds-eyebrow` vs body).
- The replacement prefers the site's own text role when it passes (brand first),
  then falls back to whichever of `#111111`/`#ffffff` measures higher, and says
  nothing when the surface cannot support the threshold at all.
- One repair per (band, role), taken from the WORST failing sample.

This is the loop that was done by hand for virtuallysrilanka (`#7a7a7a` →
`#2d3748`, 4.10:1 → 11.44:1).

### Phase 4 — Brand handoff
- `forge brand export` emits an NDS-importable bundle (tokens + brand kit stub +
  contrast report), so the same tokens drive web, block editor, email and ADS.

### Phase 4b — Non-blocking content pass *(shipped)*

`forge content-review <profile> --target <dir> [--llm]` (`lib/content-review.ts`):

- **Deterministic** (the gate): title/meta length, h1 count, heading order,
  sentence length, Flesch Reading Ease, word count, CTA presence.
- **Advisory** (Ollama :11434 / LM Studio :1234 over the OpenAI-compatible route,
  `temperature: 0`): tone, clarity, SEO and CTA notes, flattened to `warn` and
  never failing a run unless `--strict-llm`.

`--from-html <file>` extracts from a SAVED document without a browser
(`extractFromHtml`), which is what makes the weekly pass portable: a forged site
is statically built, so the served HTML *is* the page. `.github/workflows/forge-content-review.yml`
uses it on a Monday cron, fetches each profile's live origin with `curl`, and
publishes a report per site as an artifact plus the run summary. Advisory by
design — copy quality is editorial and must never block a deploy, which is also
why the LLM half stays opt-in (a hosted runner has no local runtime).

Model selection skips embeddings, speech and OCR models and prefers a text model
over a vision-first build; the timeout is 120 s because a cold model load takes
30-90 s. A non-JSON reply gets one repair attempt before the pass reports
"skipped".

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
| `compose --rendered`: CSS-applied, live dead space, element-surface contrast | `lib/rendered-audit.ts`, `tests/rendered-audit.test.ts` |
| `forge content-review`: deterministic metrics + local-model review | `lib/content-review.ts`, `tests/content-review.test.ts` |
| `content-review --from-html`: browser-free extraction + the weekly workflow | `lib/content-review.ts`, `.github/workflows/forge-content-review.yml` |
| `compose --rendered --fix`: rendered findings → profile ink pins | `lib/ink-fix.ts`, `tests/ink-fix.test.ts` |
| `type.eyebrow` pin | `lib/types.ts`, `lib/scaffold.ts` |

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

## 8. Token derivation completeness (2026-12-26)

The composition token contract warned on NUGL: `tokens.missing-optional-roles
[cta, cta-ink, accent-hover]`. Two systemic gaps, both now fixed in the design
system rather than patched per profile:

- **`renderTokensDtcg` dropped ALIAS tokens.** `DEFAULT_TOKENS` carries
  `cta: var(--forge-accent)` and `cta-ink: var(--forge-accent-ink)` (the CTA
  follows the accent when a source states no distinct button fill). DTCG has no
  `var()`, so `hexOnly()` skipped both — every site without a stated CTA
  colour lost `cta` / `cta-ink` from the semantic layer. The helper now
  resolves a `var(--forge-*)` alias against the merged token map (bounded
  hops, cycle-safe) before the hex test. A value that is not hex after
  resolution (`rgb()`, a gradient) still stays CSS-only.
- **`accent-hover` was never derived.** `designToTokens` set it only when the
  source stated a hover role. It now derives the accent darkened by 8 points of
  HSL lightness (`accent #c2ff36` → `#b6ff0d`), matching the "darken 8–12% L"
  note; a source-stated `accent-hover` and any `profile.tokens` value still
  win. The template renders hover with `filter: brightness()` — the token is
  the contract role (DTCG + composition), not a CSS rule change.

Tests: `tests/design.test.ts` (derives + respects a stated hover),
`tests/scaffold.test.ts` (alias resolution + a cyclic alias falls back to
CSS-only). NUGL's profile carries explicit values for the three roles
(`sites/nugl.json` `tokens`) — the derivation makes them automatic for the
rest of the fleet.
