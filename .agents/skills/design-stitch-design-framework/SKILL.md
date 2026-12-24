---
type: Skill
name: design-stitch-design-framework
description: "Generates an initial design framework (tokens, typography, spacing, component inventory) with Google Stitch instead of hand-building one. Covers the DESIGN.md-first workflow, Stitch MCP tool sequence, prompt patterns, and handoff to the design-system and Figma/Elementor skills. Use when starting a design system from a prompt, asked to use Stitch, or a project needs a first-pass UI framework generated."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
  plugin-version: "1.1.94"
  plugin-version-tested: "1.1.94"
  last-updated: "2026-12-22"
---

# Stitch Design Framework

Use Google Stitch to produce the **first-pass design framework** for a project —
a token set, type scale, spacing rhythm, and a screen inventory — so the framework
is *generated and then curated*, not hand-built from scratch.

Stitch is a Google Labs experiment built on **Gemini 2.5 Pro**. It turns a text
prompt or an image into a UI design, iterates on it in natural language, and can
export frontend code or paste to Figma. For agent work, the important surface is
its **MCP server** at `https://stitch.googleapis.com/mcp` (remote, Google-hosted),
which exposes project/screen/design-system operations.

## When to use this skill

- "Start a design system for X", "make me a first-pass UI framework", or a project
  has brand direction but no token/component baseline yet.
- The user explicitly asks to **use Stitch** (or the `stitch` MCP server).
- You need a quick multi-screen concept set before committing to a design system.
- A generated framework needs to be landed into the repo as tokens/DESIGN.md and
  handed off to `design-figma-to-elementor` or the NDS design-system flow.

**Do not use it** for: final production UI (Stitch output is a starting point —
it is design-grade, not production-grade); pixel-perfect replication of an
existing design (start from the design's own tokens instead); or brand identity
(logo/voice) — that is `design-brand-kit`.

## Mental model

```
Brand intent (prompt / images / brief)
        │
        ▼
  DESIGN.md  ──upload_design_md──►  Stitch project
        │                              │
        │                         create_design_system_from_design_md
        │                              │
        │                    generate_screen_from_text  (first screen)
        │                              │
        │                    generate_screen_from_text  (reuse designSystem id)
        │                              │
        │                    generate_variants / edit_screens
        │                              │
        ▼                              ▼
  Curate + commit  ◄── download_file (HTML) / screen details
        │
        ▼
  design tokens + component inventory  ─► handoff (Figma/Elementor, NDS, repo CSS)
```

**Stitch is a generator, not a source of truth.** The committed framework lives
in the repo (tokens, DESIGN.md, component list); Stitch screens are the
exploration that produced it.

## The DESIGN.md-first workflow

A `DESIGN.md` is a markdown description of the design system — color roles,
type scale, spacing, radii, elevation — that Stitch consumes so generated
screens stay on-brand. Authoring it *first* is what makes the output a framework
instead of a pile of unrelated screens.

### Stage 0 — Brief (no tools)

Collect, in one short brief: product name, audience, personality (3 adjectives),
must-have screens, and any fixed brand constraints (existing logo color, required
font, accessibility target). Reuse `design-brand-kit` outputs if they exist.
Keep the brief to a few lines — a long brief does not improve output and costs
more to re-prompt.

### Stage 1 — Author DESIGN.md

Copy `reference/DESIGN.md.template`, fill it, and keep it in the project (e.g.
`docs/design/DESIGN.md`). It must state **roles, not hex guesses** — e.g.
`surface`, `on-surface`, `primary`, `primary-contrast` — so the token mapping
into CSS is mechanical. Start from the template; do not invent a new file shape.

**Follow the official DESIGN.md format** (Google Labs, `google-labs-code/design.md`,
apache-2.0, **alpha**): YAML front-matter tokens (`colors`, `typography`,
`rounded`, `spacing`, `motion`, `components`) + canonical `##` sections in order
(Overview, Colors, Typography, Layout, Elevation, Shapes, Motion, Voice,
Components, Do's and Don'ts). Tokens support `{path.to.token}` references.

Validate before upload (catches broken refs, WCAG-AA contrast pairs, section
order, missing primary/typography):

```sh
npx -p @google/design.md designmd lint DESIGN.md
```

On Windows use the dot-free `designmd` alias (the `design.md` bin name collides
with Markdown file association); elsewhere `npx @google/design.md lint …` works.
Lint returns JSON findings (exit 1 on errors) — fix errors before Stage 2.

### Stage 2 — Create the project and design system

1. `create_project` → returns `name: "projects/{id}"`; the id is the part after
   `projects/`.
2. `upload_design_md` (`projectId` + `designMdBase64` = base64 of the UTF-8
   DESIGN.md bytes) → returns `{ id, sourceScreen, width, height }`. Keep both
   `id` and `sourceScreen`.
3. `create_design_system_from_design_md` (`projectId` + `selectedScreenInstance`)
   → `selectedScreenInstance` is an **object** `{ "id": "…", "sourceScreen":
   "projects/{p}/screens/{s}" }` (the `id` is the screen-instance id from step 2,
   NOT the source screen id). Returns `{ assetId }`.

If the project already has a design system, skip 2–3 and pass its id into every
`generate_screen_from_text` call — **do not create a second one**; mixed design
systems are the main cause of inconsistent screens.

### Stage 3 — Generate the screen inventory

Call `generate_screen_from_text` once per screen in the brief, **always passing
the design-system id** (the `assetId` from Stage 2). Order: the primary screen
first (it anchors the visual language), then the screens that share its
components, then secondary/edge screens. Keep prompts to the screen's job + the
components it needs; the design system carries the look.

Returns `{ projectId, sessionId, outputComponents: [...] }`. Each output component
is a `design` with `screens[]` (each has `id`, `title`, `htmlCode`, `screenshot`)
or a `designSystem` — read the screen's `htmlCode.name` / `screenshot.name` for
`download_file` in Stage 5. If `designSystem` is omitted the call auto-creates
one from the prompt — pass the Stage-2 `assetId` so screens stay on-brand.

### Stage 4 — Explore, then converge

- `generate_variants` on 1–2 key screens to compare layout axes (not all of
  them). Pick one direction, then stop.
- `edit_screens` to apply targeted natural-language fixes ("make the cards
  16px-radius, tighten the header to 56px").
- `apply_design_system` only if the design system changed after screens exist.

### Stage 5 — Land the framework in the repo

- `download_file` for the screen HTML you want to keep, and read the screen's
  details for exact colors and fonts if present.
- Normalise into **tokens** (role → value), not raw hex in components.
  Commit `DESIGN.md` + a token file. `reference/token-export.md` gives the
  exact output shapes: **CSS custom properties** (required), **DTCG JSON**
  (`*.tokens.json`, interchange), and WordPress **`theme.json`** (block-theme
  target) — with the role → token-name mapping and a contrast checklist.
  Prefer the official CLI for the mechanical formats:

  ```sh
  npx -p @google/design.md designmd export --format dtcg         DESIGN.md > tokens.json
  npx -p @google/design.md designmd export --format css-tailwind DESIGN.md > theme.css
  ```

  The CLI does **not** emit WordPress `theme.json` — hand-map that from
  `reference/token-export.md` (the WP-specific part the CLI doesn't cover).
- Write a short **component inventory**: the 6–12 primitives the screens
  actually used (button, input, card, nav, badge…) — this is the usable half of
  "framework".

### Stage 6 — Handoff

- WordPress/Elementor target → `design-figma-to-elementor` (export via Paste to
  Figma) or the NDS design-system path.
- Tokens/theme only → hand the token file to `design-color-systems` /
  `design-typography` for access/contrast checks.
- Never publish from Stitch; output is a draft artefact by definition.

## Stitch MCP tool surface

Use these exact tool names (they are what the Stitch MCP server exposes):

| Tool | Use in this pipeline |
|---|---|
| `list_projects` / `get_project` | Discover project id and screen-instance ids |
| `create_project` | Stage 2 start |
| `upload_design_md` | Stage 2 — upload DESIGN.md (base64) |
| `create_design_system_from_design_md` | Stage 2 — build DS from the upload |
| `create_design_system` / `update_design_system` | Only if there is no DESIGN.md yet |
| `list_design_systems` | Read back the project's design systems (asset ids) |
| `apply_design_system` | Re-apply to existing screen instances |
| `generate_screen_from_text` | Stage 3 — one call per screen |
| `generate_variants` | Stage 4 — explore, then pick |
| `edit_screens` | Stage 4 — targeted fixes |
| `get_screen` / `list_screens` | Read back results |
| `update_project` | Arrange/label/hide screen instances on the canvas |
| `update_screen` | Push corrected HTML into a screen |
| `download_file` | Stage 5 — pull HTML/screenshot |
| `delete_project` | Only with explicit confirmation |

Verified parameter conventions (live `tools/list`, 18 tools):
- `upload_design_md` takes **`projectId`** (no `projects/` prefix) and
  **`designMdBase64`** (base64 of the DESIGN.md bytes; must decode to valid UTF-8).
  Returns `{ id, sourceScreen, width, height }`.
- `create_design_system_from_design_md` takes `projectId` + `selectedScreenInstance`,
  where `selectedScreenInstance` is an **object** `{ id, sourceScreen }` (see
  Stage 2); optional `deviceType`. Returns `{ assetId }`.
- `generate_screen_from_text` requires `projectId` + `prompt`, optional
  `designSystem` (asset id), `deviceType`, `modelId`. Returns
  `{ projectId, sessionId, outputComponents }`.
- `generate_variants` requires `projectId`, `selectedScreenIds`, `prompt`,
  `variantOptions`.
- `apply_design_system` requires `projectId`, `selectedScreenInstances`, `assetId`.
- Resource names (not bare ids) take the `projects/{id}/...` form for
  `get_project`, `get_screen`, `update_screen`, `download_file`.

Verified end-to-end smoke test (2026-12-23): create_project → upload_design_md →
create_design_system_from_design_md → generate_screen_from_text → delete_project
all succeed against the hosted endpoint.

Tool availability depends on the MCP connection; if a tool is missing, do not
invent it — fall back to `create_design_system` + `generate_screen_from_text`.
The hosted endpoint exposes the upstream Stitch tools only (no proxy
`build_site` / `get_screen_code` / `get_screen_image` helpers) — pull screen
content with `download_file` instead.

## Prompt patterns (what works)

- **Brief → DESIGN.md**: "Design system for a [audience] [product]. Personality:
  [3 adjectives]. Focus on [primary screen]. Generate a DESIGN.md with color
  roles, a type scale, spacing (4/8 rhythm), radii, and elevation."
- **Screen**: "[Screen name]. Use the design system. Needs: [3–5 components]."
- **Variant**: "Try [axis] only: [e.g. denser information, larger hero]."
- **Fix**: "Keep layout; change [specific element] to [value]."

Avoid: "make it look better" (vague), multi-axis variants at once, and asking
for production code — ask for design, then pull the HTML as reference.

## Guardrails

- **Generated is not approved.** Every framework is a draft a human accepts;
  say so when handing it off.
- **Accessibility is not automatic.** Run the palette through contrast checks
  (`design-color-systems`) before committing — Stitch does not guarantee AA.
- **No secrets, no real customer data** in prompts or DESIGN.md.
- **One design system per project.** Re-apply, don't recreate.
- **Cost/rate limits:** Stitch is a hosted Google Labs service; keep `generate_variants`
  and repeated generation bounded to what Stage 4 needs.

## Reference

- `reference/DESIGN.md.template` — the fill-in shape for Stage 1.
- `reference/token-export.md` — Stage 5 output shapes: role → token naming,
  CSS custom properties, DTCG JSON, WordPress `theme.json`, contrast checklist.

## MCP connection (Zed)

Use Google's **hosted** Stitch MCP server at `https://stitch.googleapis.com/mcp`
(remote, official). In Zed's `context_servers` give it a `url` and an
`X-Goog-Api-Key` header, keeping the key in the Zed secret store rather than
committing it (the repo's `.zed/settings.json` carries a commented `stitch`
template for this reason):

```jsonc
"stitch": {
  "url": "https://stitch.googleapis.com/mcp",
  "headers": { "X-Goog-Api-Key": "…" }
}
```

Confirm the server is active in **Settings → AI → MCP Servers** before Stage 2 —
the tool names above only exist when the server is connected, and you should
reconcile the table against the live `tools/list` once (upstream names can move).
The community `@_davideast/stitch-mcp` proxy (with its extra virtual tools) is
also an option, but not required for the framework stage.
