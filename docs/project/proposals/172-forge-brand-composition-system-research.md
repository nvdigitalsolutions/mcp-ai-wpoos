# 172 — Forge Brand & Composition System: Research

- **Status:** Research complete; proposal at [172-forge-brand-composition-system-proposal.md](172-forge-brand-composition-system-proposal.md)
- **Date:** 2026-11-29
- **Scope:** `examples/nvoos-astro-forge`, `/addons/nvoos-design-system`, `packages/nvoos-design-import`
- **Case study:** `virtuallysrilanka.com` (rebuilt 2026-11-29 from a measured WordPress source)

## 1. What prompted this

The Virtually Sri Lanka rebuild was, by the forge's own measures, *faithful*: band
heights matched the source, every colour was pinned to a measured value, all 2,429
forge tests passed. It still felt wrong on the page:

| Symptom | Measured cause |
|---|---|
| Copy touched the panel edge | `.elementor-widget-wrap` measured `padding: 0` — the source really did render flush |
| A "green button" appeared on a red-brand site | the DTCG **semantic** layer omitted `accent`, so any consumer that reads the token contract fell back to the template default `#0f6b4f` |
| Three panels, three different heights | the measured row was `align-items: start`; the 40 px gutter pushed two lanes past the third |
| 170–330 px of dead space under four bands | a `min-height` floor with top-aligned content |
| Photo panel cropped from one corner | measured `background-size: auto` (the source's builder never set one) |

Every one of these is a **composition** failure, not a parity failure. The forge had
no vocabulary for composition, so each site had to be fixed by hand.

## 2. Industry guidance

### 2.1 Spacing and rhythm

- **4pt/8pt base scale.** Margins, padding, gaps and component heights resolve to
  multiples of 8 (with 4 as the half-step). This is the dominant UI convention and
  maps 1:1 onto design-tool auto-layout and CSS tokens
  ([Cieden](https://cieden.com/book/sub-atomic/spacing/spacing-best-practices),
  [Grid Maker Pro](https://gridmakerpro.com/learn/web-design-grid-systems-12-column-baseline-8pt/)).
- **Vertical rhythm** — line-height and block spacing share one baseline multiple,
  so adjacent blocks do not drift.
- **Proximity / the internal ≤ external rule.** Space *within* a component must be
  less than the space *between* components. A panel whose copy sits flush violates
  this at 0 px; a 40 px gutter restores the "copy belongs to the panel" reading.
- **rem, not px, for padding on text containers.** WCAG 2.2 requires content to
  survive 200% zoom (1.4.4); px padding on a text box clips at zoom
  ([UI/UX Atlas](https://uiuxatlas.com/lessons/visual-design/spacing-rhythm-and-the-8pt-grid/)).

### 2.2 Optical balance

- The **optical centre sits above the geometric centre** (roughly 45% down a
  viewport). A block that is mathematically centred reads as *low*; the convention
  is to bias the top gap slightly smaller than the bottom
  ([UX Pilot](https://uxpilot.ai/blogs/web-design-principles)).
- A band with a measured height and content shorter than it has two honest options:
  **centre the block** (equal gaps) or **bias** it (≈45/55). Top-aligning it and
  leaving the remainder at the bottom is the one option that always reads as a bug.
- **Rule of thirds** is a *proportion heuristic for dividing a frame* — useful for
  copy/media splits (≈33/67, 67/33) and for placing a focal subject off-centre. It
  is not a spacing rule and should not be applied to vertical padding; the evidence
  for it is photographic convention, not usability measurement. Treat it as one
  option in a split-ratio tool (thirds, halves, golden ≈38/62) rather than a law.

### 2.3 Design tokens

- The consensus architecture is **three tiers**: *primitive* (raw palette/scale) →
  *semantic* (role: `surface`, `text-primary`, `accent`, `border`, `focus-ring`) →
  *component* (only where a component must diverge)
  ([Adamarant](https://adamarant.com/en/blog/design-token-naming-conventions-a-3-tier-system-that-scales),
  [Sujeet Jaiswal](https://sujeet.pro/articles/design-tokens-and-theming)).
- **A component token that points straight at a primitive opts out of theming** for
  itself. The corollary matters here: a *semantic* role that is simply **absent** is
  worse than a badly chosen one, because every consumer silently invents its own
  default ([PIXMA](https://pixmauxguides.com/guide/design-tokens-naming-system)).
- If starting from nothing, **write the semantic tier first**, then build the
  primitives that feed it ([Pegasus](https://www.pegasusdesignsystem.com/blog/what-are-design-tokens)).
- **DTCG 2025.10** is the stable interchange format (`$value`, `$type`,
  `$description`) — the format the forge already emits
  ([HorizonX](https://horizonx.so/blog/design-tokens-guide-2026)).

## 3. What `/addons/nvoos-design-system` already provides

The standalone NDS plugin (Proposal 169) is the brand-ops authority and already
implements the model the forge is missing:

- **~70 tokens across eight groups** — colours, typography, spacing, borders,
  shadows, sizing, transitions, email.
- A **canonical semantic role set**, which is the vocabulary the forge should adopt:

  ```text
  color_surface        color_surface_hover   color_text_primary
  color_text_secondary color_accent          color_accent_hover
  color_border         color_border_strong   color_focus_ring
  color_success        color_warning
  space_xs … space_xl  gap_grid              radius_sm … radius_lg
  ```

- **DTCG import/export** with `$extends`, `$root`, alias resolution and **circular
  reference detection**, transactional (all-or-nothing) imports.
- A **contrast auditor** whose pairs are declared by role, including
  *"Button text on accent"* and *"Focus ring against surface"*.
- Presets (minimal / ecommerce / directory) and a brand-kit record that references
  tokens by id, so one edit propagates to web, editor and email.

The forge's own `lib/contrast.ts` was already modelled on this (its `AUDIT_PAIRS`
audit `accent-ink/accent`), but the **document it emits** shipped an incomplete
semantic layer — the audit and the contract had drifted apart.

## 4. Case-study measurements (virtuallysrilanka.com)

All figures below are from the live deploy `handdeploy-20261129T1820Z`, measured at
1440 px.

**Bands (before → after)**

| Band | Height | Top gap / bottom gap before | After | Fix |
|---|---|---|---|---|
| `dbd1518` hero | 900 | 0 / 285 | **142 / 142** | `valign: center` |
| `9c37fd4` about | 680 | 0 / 292 | **93 / 93** | `valign: center` |
| `8d6ec26` wifi | 869 | 0 / 251 | **103 / 103** | `valign: center` |
| `bfaba9f` features | 1,177 | 100 / 130 | unchanged | already padded |
| `116ce85` services | 536 (broken) → 685 | 3 columns stacked to 1,654 | **633, lanes 429/429/567** | lane grid + gutter + stretch |
| `a5d0ddc` hardware | 474 | 100 / 295 | **184 / 212** | `valign: center` |
| `ccdbf50` contact | 900 | 0 / 292, `h1` clipped | **127 / 127** | `valign: center` |

**Composition defects fixed**

| Defect | Root cause | Fix |
|---|---|---|
| Three panels stacked full-width | the lane grid only targeted the newer `.e-con-inner` structure, not legacy `.elementor-section > .elementor-container` | emit the same grid for both containers |
| Unequal panel heights | grid hard-coded `align-items: start` | honour `rowLayout.align: stretch` |
| Copy flush to panel edge | measured `padding: 0` on `.elementor-widget-wrap` | `box` pin: 40 / 32 / 20 px per device |
| Photo cropped from a corner | measured `background-size: auto` | authored `bgFit` (default `cover`) + centre/no-repeat |
| Grey body copy on a black panel | `columns[].ink` emitted but never applied to a text band | lane-scoped ink rule |
| Dead asset URLs | 16 `wp-content/uploads/...` links now 404 | rewritten to localized `/media/<hash>-…` |

**Token contract (before → after)**

```text
before: semantic.color = { ink, muted, accent-ink, line, line-strong }     ← no accent
after:  semantic.color = { surface, ink, muted, accent, accent-ink, cta,
                           cta-ink, line, line-strong, focus-ring }        ← complete
```

`accent = #dd3333`, `accent-ink = #ffffff` (luminance-derived, 4.65:1),
`focus-ring = #dd3333`.

## 5. Findings

1. **Measured parity is necessary but not sufficient.** Six of the seven defects
   above were *faithful* reproductions of a source that was itself unbalanced.
2. **A token contract with holes fails silently.** The contrast gate treated a
   missing role as "not auditable" (a warning) rather than a failure, so an absent
   `accent` passed every gate and rendered the template's green.
3. **The design system already solved the vocabulary.** Adopting its role names,
   its DTCG dialect and its contrast pairs costs nothing and makes forged sites
   importable into NDS/ADS without translation.
4. **Composition needs explicit, pinnable facts.** Parity facts (what the source
   did) and composition facts (what the band should do) are different things and
   must not share a slot; the forge already had this split for `box`/`elements`
   and now also has it for `rowLayout` and `valign`.
5. **Hand-deploy is the right escape hatch for odd sources,** but it must not be
   where the design system is re-invented per site.
